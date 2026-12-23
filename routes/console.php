<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('queue:work --stop-when-empty --tries=3 --timeout=30 --max-time=50')
    ->name('queue-work-default')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();

Schedule::command('auth:clear-resets')
    ->everyFifteenMinutes()
    ->withoutOverlapping(5);

Schedule::command('activitylog:clean --force')
    ->daily()
    ->withoutOverlapping(10);

Schedule::command('logs:clean --days=30 --truncate-single')
    ->monthlyOn(1, '02:00')
    ->withoutOverlapping(10);
