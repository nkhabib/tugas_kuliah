<?php

namespace App\Console\Commands;

use App\Support\ErrorLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

class CleanLogsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'logs:clean
        {--days=30 : Hapus berkas log yang lebih lama dari jumlah hari ini}
        {--truncate-single : Kosongkan laravel.log aktif apabila menggunakan channel single}
        {--dry-run : Tampilkan berkas yang akan dibersihkan tanpa menghapus}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Bersihkan berkas log aplikasi lama secara berkala (default setiap bulan / > 30 hari).';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = max(0, (int) $this->option('days'));
        $truncateSingle = (bool) $this->option('truncate-single');
        $dryRun = (bool) $this->option('dry-run');
        $logDirectory = storage_path('logs');

        if (! File::isDirectory($logDirectory)) {
            $this->info('Direktori storage/logs tidak ditemukan.');

            return self::SUCCESS;
        }

        $cutoffTimestamp = now()->subDays($days)->getTimestamp();
        $deletedCount = 0;
        $truncatedCount = 0;

        try {
            foreach (File::files($logDirectory) as $file) {
                $extension = strtolower($file->getExtension());
                $filename = $file->getFilename();

                if ($extension !== 'log') {
                    continue;
                }

                $path = $file->getPathname();
                $isActiveSingle = $filename === 'laravel.log';

                if ($isActiveSingle && $truncateSingle) {
                    if ($dryRun) {
                        $this->line("[DRY RUN] Truncate: {$filename}");
                    } else {
                        File::put($path, '');
                        $truncatedCount++;
                    }

                    continue;
                }

                if ($isActiveSingle) {
                    continue;
                }

                if ($file->getMTime() <= $cutoffTimestamp) {
                    if ($dryRun) {
                        $this->line("[DRY RUN] Delete: {$filename}");
                    } elseif (File::delete($path)) {
                        $deletedCount++;
                    }
                }
            }
        } catch (Throwable $exception) {
            ErrorLogger::log($exception, __METHOD__, [
                'directory' => $logDirectory,
                'days' => $days,
            ]);

            $this->error('Gagal membersihkan berkas log: '.$exception->getMessage());

            return self::FAILURE;
        }

        if (! $dryRun && ($deletedCount > 0 || $truncatedCount > 0)) {
            Log::info('Monthly log cleanup completed.', [
                'days' => $days,
                'deleted_files' => $deletedCount,
                'truncated_files' => $truncatedCount,
            ]);
        }

        $this->info("Pembersihan log selesai: {$deletedCount} berkas dihapus, {$truncatedCount} berkas dikosongkan.");

        return self::SUCCESS;
    }
}
