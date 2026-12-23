<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class CleanLogsCommandTest extends TestCase
{
    public function test_clean_logs_command_deletes_old_rotated_logs_and_optionally_truncates_single_log(): void
    {
        $logDir = storage_path('logs');
        File::ensureDirectoryExists($logDir);

        $oldLog = $logDir.'/laravel-test-old.log';
        $freshLog = $logDir.'/laravel-test-fresh.log';
        $singleLog = $logDir.'/laravel.log';
        $hadSingleLog = File::exists($singleLog);
        $originalSingle = $hadSingleLog ? File::get($singleLog) : '';

        File::put($oldLog, 'old log line');
        touch($oldLog, now()->subDays(35)->getTimestamp());

        File::put($freshLog, 'fresh log line');
        touch($freshLog, now()->subDays(5)->getTimestamp());

        File::put($singleLog, 'single log line');

        try {
            $this->artisan('logs:clean', ['--days' => 30, '--dry-run' => true])
                ->assertSuccessful();

            $this->assertFileExists($oldLog);
            $this->assertFileExists($freshLog);

            $this->artisan('logs:clean', ['--days' => 30, '--truncate-single' => true])
                ->assertSuccessful();

            $this->assertFileDoesNotExist($oldLog);
            $this->assertFileExists($freshLog);
            $this->assertStringNotContainsString('single log line', File::get($singleLog));
        } finally {
            File::delete([$oldLog, $freshLog]);

            if ($hadSingleLog) {
                File::put($singleLog, $originalSingle);
            } else {
                File::delete($singleLog);
            }
        }
    }

    public function test_logging_config_defaults_to_daily_rotation_with_30_day_retention(): void
    {
        $this->assertSame(30, config('logging.channels.daily.max_files'));
        $this->assertSame(1, config('logging.channels.monthly.max_files'));
    }
}
