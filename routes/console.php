<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('payments:expire-windows')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('enrolments:expire-holds')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('data:prune')
    ->dailyAt('02:30')
    ->withoutOverlapping();

Schedule::command('alerts:health')
    ->everyFiveMinutes();

Schedule::command('reminders:send')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('blog:publish-scheduled')
    ->everyMinute()
    ->withoutOverlapping();
