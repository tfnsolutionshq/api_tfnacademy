<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Services\Alerts\GoogleChatAlerter;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Support\Str;

final class AlertOnFailedScheduledTask
{
    public function __construct(
        private readonly GoogleChatAlerter $alerter,
    ) {}

    public function __invoke(ScheduledTaskFailed $event): void
    {
        $command = (string) $event->task->command;
        // The stored command includes the PHP binary path; only the artisan part is useful.
        $name = $command !== ''
            ? trim(Str::after($command, 'artisan'), " '\"")
            : (string) ($event->task->description ?? 'closure');

        $this->alerter->send('A scheduled task failed', [
            'Task' => $name,
            'Error' => class_basename($event->exception),
        ], "schedule|{$name}");
    }
}
