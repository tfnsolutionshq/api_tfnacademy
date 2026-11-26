<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as MonologLogger;
use Monolog\LogRecord;
use Throwable;

/**
 * Log "tap" that removes personal data and secrets before a line is written (NDPA): email addresses, Nigerian
 * phone numbers, tokens in links and the values quoted in database errors.
 */
final class RedactPersonalData
{
    private const PATTERNS = [
        // Laravel appends the full statement, values included, to database error messages.
        '/\((?:Connection: [^()]*?, )?(?:[A-Za-z]+: [^,()]*, )*SQL: .*\)/s' => '(SQL removed)',
        '/Duplicate entry \'.*?\' for key/s' => "Duplicate entry '[value]' for key",
        '/[A-Za-z0-9._+\-]+(?:@|%40)[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/' => '[email]',
        '/(?<![\w.])(?:\+?234|0)[789][01]\d{8}(?!\d)/' => '[phone]',
        '#(password-reset/)[A-Za-z0-9._\-]+#' => '$1[token]',
        '/\b(token|signature|key|secret|password|authorization)=([^&\s"\']+)/i' => '$1=[redacted]',
        '/Bearer\s+[A-Za-z0-9|._\-]+/' => 'Bearer [token]',
        '/\bsk_(?:live|test)_[A-Za-z0-9]+/' => '[secret]',
    ];

    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof MonologLogger) {
            $monolog->pushProcessor(static fn (LogRecord $record): LogRecord => $record->with(
                message: self::clean($record->message),
                context: self::cleanArray($record->context),
                extra: self::cleanArray($record->extra),
            ));
        }
    }

    public static function clean(string $text): string
    {
        return (string) preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function cleanArray(array $values): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = match (true) {
                is_string($value) => self::clean($value),
                is_array($value) => self::cleanArray($value),
                $value instanceof Throwable => self::summarise($value),
                // Models and other objects would be serialised with all their fields.
                is_object($value) => '['.$value::class.']',
                default => $value,
            };
        }

        return $values;
    }

    /**
     * Class, cleaned message and file:line frames. Frame arguments are left out because they can hold anything.
     */
    private static function summarise(Throwable $e): string
    {
        $frames = [$e->getFile().':'.$e->getLine()];

        foreach (array_slice($e->getTrace(), 0, 30) as $frame) {
            if (isset($frame['file'], $frame['line'])) {
                $frames[] = $frame['file'].':'.$frame['line'];
            }
        }

        $summary = $e::class.': '.self::clean($e->getMessage())."\n".implode("\n", $frames);

        return $e->getPrevious() !== null ? $summary."\nCaused by ".self::summarise($e->getPrevious()) : $summary;
    }
}
