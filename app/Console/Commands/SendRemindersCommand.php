<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Notifications\SendScheduledReminders;
use Illuminate\Console\Command;

class SendRemindersCommand extends Command
{
    protected $signature = 'reminders:send';

    protected $description = 'Send session and payment-window reminders that staff have switched on';

    public function handle(SendScheduledReminders $reminders): int
    {
        $this->info(sprintf('Sent %d session and %d payment reminders.', $reminders->sessions(), $reminders->payments()));

        return self::SUCCESS;
    }
}
