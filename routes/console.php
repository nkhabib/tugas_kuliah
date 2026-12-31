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

Schedule::command('queue:work --queue=ai-articles --stop-when-empty --tries=2 --timeout=180 --max-time=540')
    ->name('queue-work-ai-articles')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('articles:generate-trends')
    ->dailyAt('06:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(15);

Schedule::command('auth:clear-resets')
    ->everyFifteenMinutes()
    ->withoutOverlapping(5);

Schedule::command('activitylog:clean --force')
    ->daily()
    ->withoutOverlapping(10);

Schedule::command('logs:clean --days=30 --truncate-single')
    ->monthlyOn(1, '02:00')
    ->withoutOverlapping(10);
