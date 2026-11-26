<?php

declare(strict_types=1);

namespace App\Services\Alerts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PDOException;
use Symfony\Component\Console\Exception\ExceptionInterface as ConsoleUsageException;
use Throwable;

/**
 * Posts short operational alerts to Google Chat.
 *
 * - Never sends exception messages, request data or URLs with values: they can hold names, emails, phone numbers
 *   and tokens (NDPA). The details stay in the server log.
 * - Sends directly, not through the queue, so a broken queue can still be reported.
 * - Never throws: an alert must not break the request or job it is reporting.
 */
final class GoogleChatAlerter
{
    private bool $sending = false;

    public function enabled(): bool
    {
        return trim((string) config('alerts.google_chat.webhook_url')) !== '';
    }

    /**
     * @param  array<string, string>  $facts  label => value; must not contain personal data
     * @param  string  $fingerprint  alerts with the same fingerprint are sent once per dedupe period
     * @return bool whether the alert reached Google Chat
     */
    public function send(string $title, array $facts, string $fingerprint): bool
    {
        // The guard stops a failure while sending from raising another alert.
        if ($this->sending || ! $this->enabled()) {
            return false;
        }

        $this->sending = true;

        try {
            if (! $this->allowed($fingerprint)) {
                return false;
            }

            $response = Http::connectTimeout(2)->timeout(3)->post(
                trim((string) config('alerts.google_chat.webhook_url')),
                ['text' => $this->format($title, $facts)],
            );

            if (! $response->successful()) {
                Log::warning('Alert was refused by Google Chat', ['status' => $response->status()]);

                return false;
            }

            return true;
        } catch (Throwable $e) {
            // Class only: a connection error message quotes the webhook URL, which is a secret.
            Log::warning('Alert could not be sent', ['exception' => $e::class]);

            return false;
        } finally {
            $this->sending = false;
        }
    }

    /**
     * Reports an unexpected error. Where it happened is included, what it said is not.
     */
    public function exception(Throwable $e): void
    {
        // A mistyped artisan command is not an incident.
        if (! $this->enabled() || $e instanceof ConsoleUsageException) {
            return;
        }

        $location = $this->location($e);
        $facts = [
            'Where' => $this->context(),
            'Error' => class_basename($e),
            'At' => $location,
        ];

        if ($e instanceof PDOException || $e->getPrevious() instanceof PDOException) {
            $facts['Database code'] = (string) $e->getCode();
        }

        $this->send('Something went wrong', $facts, 'exception|'.$e::class.'|'.$location);
    }

    private function allowed(string $fingerprint): bool
    {
        try {
            $cache = $this->cache();
            $dedupe = (int) config('alerts.dedupe_seconds', 300);

            if ($dedupe > 0 && ! $cache->add('alert:'.sha1($fingerprint), 1, $dedupe)) {
                return false;
            }

            $hour = 'alert:hour:'.now()->format('YmdH');
            $cache->add($hour, 0, 3600);

            return (int) $cache->increment($hour) <= (int) config('alerts.max_per_hour', 30);
        } catch (Throwable) {
            // Repeat tracking is unavailable: reporting twice is better than not at all.
            return true;
        }
    }

    private function cache(): Repository
    {
        return Cache::store((string) config('alerts.cache_store', 'file'));
    }

    /**
     * @param  array<string, string>  $facts
     */
    private function format(string $title, array $facts): string
    {
        $lines = [sprintf('🚨 *%s* [%s] — %s', config('app.name'), app()->environment(), $title)];

        foreach ($facts as $label => $value) {
            $lines[] = "• {$label}: {$value}";
        }

        $lines[] = '• Time: '.CarbonImmutable::now((string) config('tfn.display_timezone', 'Africa/Lagos'))->format('d M Y H:i');

        return implode("\n", $lines);
    }

    /**
     * The route pattern or command name, never the actual URL or arguments.
     */
    private function context(): string
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            $command = $_SERVER['argv'][1] ?? 'unknown';

            return 'command '.(is_string($command) ? $command : 'unknown');
        }

        $route = request()->route();

        return request()->method().' '.(is_object($route) ? $route->uri() : 'unmatched route');
    }

    /**
     * First line of our own code involved, so a database error does not just point into the framework.
     */
    private function location(Throwable $e): string
    {
        $base = base_path().DIRECTORY_SEPARATOR;
        $frames = [['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()];

        foreach ($frames as $frame) {
            $file = $frame['file'] ?? '';

            if (str_starts_with($file, $base) && ! str_starts_with($file, $base.'vendor')) {
                return str_replace('\\', '/', substr($file, strlen($base))).':'.($frame['line'] ?? 0);
            }
        }

        return basename($e->getFile()).':'.$e->getLine();
    }
}
