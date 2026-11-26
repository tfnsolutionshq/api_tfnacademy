<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Alerts\GoogleChatAlerter;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class TestAlertCommand extends Command
{
    protected $signature = 'alerts:test';

    protected $description = 'Send a test message to the Google Chat alert space';

    public function handle(GoogleChatAlerter $alerter): int
    {
        if (! $alerter->enabled()) {
            $this->error('GOOGLE_CHAT_WEBHOOK_URL is empty, so alerts are off. Set it, then run: php artisan config:clear');

            return self::FAILURE;
        }

        if (! $alerter->send('Test alert', ['Message' => 'Alerts are working.'], 'test|'.Str::uuid()->toString())) {
            $this->error('The test alert was not delivered. Check the webhook URL and the log.');

            return self::FAILURE;
        }

        $this->info('Test alert sent. Check your Google Chat space.');

        return self::SUCCESS;
    }
}
