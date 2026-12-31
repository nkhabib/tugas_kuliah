<?php

namespace App\Console\Commands;

use App\Jobs\GenerateTrendArticleJob;
use App\Services\AiArticle\AiArticleContract;
use App\Services\AiArticle\GoogleTrendsContract;
use App\Support\ErrorLogger;
use App\Support\TelegramNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class GenerateTrendArticlesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'articles:generate-trends
        {--limit= : Jumlah artikel Google Trends yang akan dibuat (1-10)}
        {--topic= : Uji pembuatan 1 artikel dari topik kustom tertentu}
        {--sync : Jalankan langsung di terminal tanpa masuk antrean queue}
        {--dry-run : Tampilkan daftar topik Google Trends Indonesia yang akan diproses tanpa memanggil AI}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Ambil topik trending Indonesia (24 jam) dari Google Trends dan buat artikel lengkap dengan cover serta gambar konten (Gemini + fallback Cloudflare).';

    /**
     * Execute the console command.
     */
    public function handle(
        GoogleTrendsContract $trendsService,
        AiArticleContract $aiArticleService,
    ): int {
        $dryRun = (bool) $this->option('dry-run');
        $runSync = (bool) $this->option('sync');
        $customTopic = trim((string) ($this->option('topic') ?? ''));

        if ($customTopic !== '') {
            $topics = [[
                'title' => $customTopic,
                'approx_traffic' => null,
                'pub_date' => now()->toRfc2822String(),
                'news_items' => [],
            ]];
        } else {
            $rawLimit = $this->option('limit');
            $limit = ($rawLimit !== null && $rawLimit !== '')
                ? (int) $rawLimit
                : (int) config('services.google_trends.daily_limit', 5);

            if ($limit < 1 || $limit > 10) {
                $this->error('Opsi --limit harus bernilai antara 1 sampai 10.');

                return self::FAILURE;
            }

            try {
                $topics = $trendsService->fetchFreshTopics($limit);
            } catch (InvalidArgumentException $exception) {
                Log::channel('article_ai_generate')->warning('Failed to fetch Google Trends topics.', [
                    'error' => $exception->getMessage(),
                ]);
                $this->error($exception->getMessage());

                return self::FAILURE;
            } catch (Throwable $exception) {
                ErrorLogger::log($exception, __METHOD__, channel: 'article_ai_generate');
                $this->error('Terjadi kesalahan saat mengambil data Google Trends Indonesia. Cek log article_ai_generate.');

                return self::FAILURE;
            }
        }

        if ($topics === []) {
            $this->warn('Tidak ada topik Google Trends baru yang belum pernah dibuat menjadi artikel.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info('Mode dry-run: '.count($topics).' topik Google Trends Indonesia siap diproses (tanpa memanggil AI).');
            $this->table(
                ['Topik', 'Estimasi Trafik', 'Berita Terkait', 'Tanggal'],
                array_map(static fn (array $topic): array => [
                    $topic['title'],
                    $topic['approx_traffic'] ?? '-',
                    count($topic['news_items']),
                    $topic['pub_date'] ?? '-',
                ], $topics),
            );

            return self::SUCCESS;
        }

        if (! $runSync) {
            $delayStep = max(0, (int) config('services.google_trends.job_delay_seconds', 30));

            foreach ($topics as $index => $topic) {
                $delaySeconds = $index * $delayStep;
                $pending = GenerateTrendArticleJob::dispatch($topic);

                if ($delaySeconds > 0) {
                    $pending->delay(now()->addSeconds($delaySeconds));
                }

                $this->info(sprintf(
                    '  [QUEUED] "%s" (delay: %ds, queue: ai-articles)',
                    $topic['title'],
                    $delaySeconds,
                ));
            }

            $this->newLine();
            $this->info(count($topics).' job pembuatan artikel tren telah dimasukkan ke antrean ai-articles.');

            return self::SUCCESS;
        }

        $succeeded = 0;
        $failed = 0;

        foreach ($topics as $topic) {
            $this->line("Memproses topik: {$topic['title']}");

            try {
                $result = $aiArticleService->generateFromTrendTopic($topic);
                $succeeded++;

                $this->info(sprintf(
                    '  [OK] #%d "%s" | Status: %s | Gambar: %s | Cover: %s | Inline: %s | Sumber: %d',
                    $result['article']->id,
                    $result['article']->title,
                    $result['article']->status->value,
                    $result['image_provider'],
                    $result['cover_filename'],
                    $result['inline_filename'],
                    $result['sources_count'],
                ));

                TelegramNotifier::sendTrendArticleSuccess(
                    $result['article'],
                    $topic['title'],
                    $result['image_provider'],
                    $result['sources_count'],
                );
            } catch (InvalidArgumentException $exception) {
                $failed++;
                Log::channel('article_ai_generate')->warning('AI trend article generation failed.', [
                    'topic' => $topic['title'],
                    'error' => $exception->getMessage(),
                ]);
                TelegramNotifier::sendTrendArticleFailure($topic['title'], $exception->getMessage());
                $this->error("  [GAGAL] {$exception->getMessage()}");
            } catch (Throwable $exception) {
                $failed++;
                ErrorLogger::log($exception, __METHOD__, [
                    'topic' => $topic['title'],
                ], channel: 'article_ai_generate');
                TelegramNotifier::sendTrendArticleFailure($topic['title'], $exception->getMessage());
                $this->error("  [ERROR] Terjadi kesalahan sistem saat membuat artikel untuk topik '{$topic['title']}'. Cek log article_ai_generate.");
            }
        }

        $this->newLine();
        $this->info("Selesai. Berhasil: {$succeeded}, Gagal: {$failed}.");

        return $failed > 0 && $succeeded === 0 ? self::FAILURE : self::SUCCESS;
    }
}
