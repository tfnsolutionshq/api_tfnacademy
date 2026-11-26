<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Jobs\ProcessPaystackWebhookJob;
use App\Services\Alerts\GoogleChatAlerter;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Log;

/**
 * A job that has used up its retries will not happen on its own: someone must be told.
 */
final class AlertOnFailedJob
{
    public function __construct(
        private readonly GoogleChatAlerter $alerter,
    ) {}

    public function __invoke(JobFailed $event): void
    {
        $name = $event->job->resolveName();
        $id = (string) $event->job->uuid();

        // No payload: it can hold personal data and sign-in tokens.
        Log::critical('Queued job failed', ['job' => $name, 'id' => $id, 'exception' => $event->exception::class]);

        $payment = $name === ProcessPaystackWebhookJob::class;

        $this->alerter->send(
            $payment ? 'A Paystack payment notice was not processed' : 'A queued job failed',
            [
                ...($payment ? ['Warning' => 'Money may have been received but not recorded.'] : []),
                'Job' => class_basename($name),
                'Error' => class_basename($event->exception),
                'Retry with' => "php artisan queue:retry {$id}",
            ],
            // Each lost payment notice matters; other jobs are grouped by kind.
            $payment ? "job|{$id}" : "job|{$name}",
        );
    }
}
