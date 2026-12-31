<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Jobs\GenerateTrendArticleJob;
use App\Models\Article;
use App\Models\ArticleCounter;
use App\Models\ArticleGlobalCounter;
use App\Models\Category;
use App\Models\User;
use App\Services\AiArticle\GoogleTrendsContract;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class GenerateTrendArticlesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Article::STORAGE_DISK);
        config([
            'services.google_trends.rss_url' => 'https://trends.google.com/trending/rss?geo=ID',
            'services.google_trends.daily_limit' => 5,
            'services.google_trends.author_id' => null,
            'services.google_trends.job_delay_seconds' => 30,
            'services.google_trends.timeout' => 15,
            'services.gemini.enabled' => true,
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.api_keys' => [],
            'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'services.gemini.api_revision' => '2026-05-20',
            'services.gemini.model' => 'gemini-3.6-flash',
            'services.gemini.image_model' => 'gemini-nano-banana-2.1',
            'services.gemini.thinking_level' => 'low',
            'services.gemini.use_search_grounding' => true,
            'services.gemini.timeout' => 30,
            'services.telegram.enabled' => false,
            'services.telegram.bot_token' => '',
            'services.telegram.chat_id' => '',
            'services.telegram.timeout' => 10,
            'services.cloudflare_ai.enabled' => true,
            'services.cloudflare_ai.account_id' => 'cf-account-123',
            'services.cloudflare_ai.api_token' => 'cf-token-abc',
            'services.cloudflare_ai.image_model' => '@cf/black-forest-labs/flux-1-schnell',
            'services.cloudflare_ai.steps' => 4,
            'services.cloudflare_ai.timeout' => 30,
        ]);
    }

    public function test_dry_run_fetches_indonesia_trends_and_skips_existing_topics(): void
    {
        Article::factory()->create([
            'ai_trend_topic' => 'Topik Lama Sudah Ada',
            'is_ai_generated' => true,
        ]);
        Article::factory()->trashed()->create([
            'ai_trend_topic' => 'Topik Dihapus Tetap Dilewati',
            'is_ai_generated' => true,
        ]);

        Http::fake([
            'trends.google.com/*' => Http::response($this->sampleTrendsRss([
                'Topik Lama Sudah Ada',
                'Topik Dihapus Tetap Dilewati',
                'Timnas Indonesia U-23',
                'Inovasi AI Nusantara',
            ]), 200, ['Content-Type' => 'application/rss+xml']),
        ]);

        $this->artisan('articles:generate-trends', ['--limit' => 5, '--dry-run' => true])
            ->expectsOutputToContain('Timnas Indonesia U-23')
            ->expectsOutputToContain('Inovasi AI Nusantara')
            ->doesntExpectOutputToContain('Topik Lama Sudah Ada')
            ->doesntExpectOutputToContain('Topik Dihapus Tetap Dilewati')
            ->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertSame(2, Article::withTrashed()->count());
    }

    public function test_sync_generates_article_with_gemini_cover_and_inline_image_as_pending_review(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $techCategory = Category::factory()->create(['name' => 'Teknologi', 'is_active' => true]);
        Category::factory()->create(['name' => 'Olahraga', 'is_active' => true]);

        $coverJpeg = $this->makeFakeJpeg(160, 90, 20, 40, 120);
        $inlineJpeg = $this->makeFakeJpeg(120, 90, 30, 120, 60);
        $articleJson = $this->sampleArticleJson('Perkembangan AI Nusantara 2026', 'Teknologi');

        $geminiCall = 0;

        Http::fake(function (Request $request) use (&$geminiCall, $articleJson, $coverJpeg, $inlineJpeg) {
            if (str_contains($request->url(), 'trends.google.com')) {
                return Http::response($this->sampleTrendsRss(['Inovasi AI Nusantara']), 200);
            }

            $geminiCall++;
            $body = $request->data();

            if ($geminiCall === 1) {
                $this->assertSame('gemini-3.6-flash', $body['model']);
                $this->assertSame('low', $body['generation_config']['thinking_level'] ?? null);
                $this->assertSame([['type' => 'google_search']], $body['tools']);

                return Http::response([
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [[
                            'type' => 'text',
                            'text' => "```json\n{$articleJson}\n```",
                            'annotations' => [[
                                'type' => 'url_citation',
                                'title' => 'BRIN Digital',
                                'url' => 'https://example.org/brin-digital',
                            ]],
                        ]],
                    ]],
                ], 200);
            }

            $this->assertSame('gemini-nano-banana-2.1', $body['model']);
            $this->assertSame('image', $body['response_format']['type']);
            $bytes = $geminiCall === 2 ? $coverJpeg : $inlineJpeg;

            return Http::response([
                'steps' => [[
                    'type' => 'model_output',
                    'content' => [[
                        'type' => 'image',
                        'mime_type' => 'image/jpeg',
                        'data' => base64_encode($bytes),
                    ]],
                ]],
            ], 200);
        });

        $this->artisan('articles:generate-trends', ['--limit' => 1, '--sync' => true])
            ->expectsOutputToContain('Status: pending_review | Gambar: gemini')
            ->assertSuccessful();

        Http::assertSentCount(4);

        $article = Article::query()->where('ai_trend_topic', 'Inovasi AI Nusantara')->firstOrFail();
        $this->assertTrue($article->is_ai_generated);
        $this->assertSame('gemini', $article->ai_image_provider);
        $this->assertSame(ArticleStatus::PendingReview, $article->status);
        $this->assertSame($admin->id, $article->author_id);
        $this->assertNull($article->published_at);
        $this->assertNotNull($article->ai_generated_at);
        $this->assertTrue($article->categories->contains('id', $techCategory->id));
        $this->assertTrue(Storage::disk(Article::STORAGE_DISK)->exists($article->featured_image_path));

        $inlineFiles = Article::extractInlineImageFilenames($article->content);
        $this->assertCount(1, $inlineFiles);
        $this->assertTrue(Storage::disk(Article::STORAGE_DISK)->exists(Article::INLINE_IMAGE_DIRECTORY.'/'.$inlineFiles[0]));
        $this->assertStringContainsString('## Sumber Referensi', $article->content);
        $this->assertStringContainsString('https://example.org/brin-digital', $article->content);
        $this->assertStringNotContainsString('javascript:', $article->content);
        $this->assertStringNotContainsString("\n# ", "\n".$article->content);
        $this->assertStringStartsWith('Ilustrasi AI:', (string) $article->featured_image_caption);
        $this->assertStringContainsString('*Ilustrasi AI:', $article->content);
        $this->assertSame('perkembangan-ai-nusantara-2026', $article->slug);

        $globalCounter = ArticleGlobalCounter::query()->findOrFail(ArticleGlobalCounter::SINGLETON_ID);
        $authorCounter = ArticleCounter::query()
            ->where('scope_key', ArticleCounter::authorScope($admin->id))
            ->firstOrFail();
        $this->assertSame(1, $globalCounter->pending_review_count);
        $this->assertSame(1, $authorCounter->pending_review_count);

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'articles')
                ->where('event', 'ai_trend_generated')
                ->where('subject_id', $article->id)
                ->exists(),
        );
    }

    public function test_image_generation_automatically_falls_back_to_cloudflare_when_gemini_fails(): void
    {
        $channelSpy = \Mockery::spy(Log::channel('article_ai_generate'));
        Log::shouldReceive('channel')->with('article_ai_generate')->andReturn($channelSpy);

        $this->seed(RolePermissionSeeder::class);
        User::factory()->admin()->create();
        Category::factory()->create(['name' => 'Ekonomi', 'is_active' => true]);

        $cfCoverJpeg = $this->makeFakeJpeg(160, 90, 90, 40, 20);
        $cfInlineJpeg = $this->makeFakeJpeg(120, 90, 20, 90, 120);
        $articleJson = $this->sampleArticleJson('Tren Ekonomi Digital Indonesia', 'Ekonomi');

        $geminiImageCalls = 0;
        $cfImageCalls = 0;

        Http::fake(function (Request $request) use (&$geminiImageCalls, &$cfImageCalls, $articleJson, $cfCoverJpeg, $cfInlineJpeg) {
            $url = $request->url();

            if (str_contains($url, 'trends.google.com')) {
                return Http::response($this->sampleTrendsRss(['Ekonomi Digital']), 200);
            }

            if (str_contains($url, 'generativelanguage.googleapis.com')) {
                $body = $request->data();

                if (($body['response_format']['type'] ?? null) === 'image') {
                    $geminiImageCalls++;

                    return Http::response([
                        'error' => ['message' => 'Quota exceeded for image model (limit: 0)'],
                    ], 429);
                }

                return Http::response([
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [['type' => 'text', 'text' => $articleJson]],
                    ]],
                ], 200);
            }

            if (str_contains($url, 'api.cloudflare.com')) {
                $cfImageCalls++;
                $this->assertSame('Bearer cf-token-abc', $request->header('Authorization')[0] ?? null);
                $this->assertStringContainsString('/accounts/cf-account-123/ai/run/@cf/black-forest-labs/flux-1-schnell', $url);

                $bytes = $cfImageCalls === 1 ? $cfCoverJpeg : $cfInlineJpeg;

                return Http::response([
                    'success' => true,
                    'errors' => [],
                    'result' => ['image' => base64_encode($bytes)],
                ], 200);
            }

            return Http::response([], 500);
        });

        $this->artisan('articles:generate-trends', ['--limit' => 1, '--sync' => true])
            ->expectsOutputToContain('Status: pending_review | Gambar: cloudflare')
            ->assertSuccessful();

        // Cover tries Gemini once, fails, then switches directly to Cloudflare for both cover & inline.
        $this->assertSame(1, $geminiImageCalls);
        $this->assertSame(2, $cfImageCalls);

        $article = Article::query()->where('ai_trend_topic', 'Ekonomi Digital')->firstOrFail();
        $this->assertSame('cloudflare', $article->ai_image_provider);
        $this->assertSame(ArticleStatus::PendingReview, $article->status);
        $this->assertTrue(Storage::disk(Article::STORAGE_DISK)->exists($article->featured_image_path));
        $this->assertCount(1, Article::extractInlineImageFilenames($article->content));
    }

    public function test_fails_cleanly_when_gemini_image_fails_and_cloudflare_fallback_is_not_configured(): void
    {
        $channelSpy = \Mockery::spy(Log::channel('article_ai_generate'));
        Log::shouldReceive('channel')->with('article_ai_generate')->andReturn($channelSpy);

        config([
            'services.cloudflare_ai.account_id' => '',
            'services.cloudflare_ai.api_token' => '',
        ]);

        $articleJson = $this->sampleArticleJson('Judul Tanpa Gambar', 'Umum');

        Http::fake(function (Request $request) use ($articleJson) {
            if (str_contains($request->url(), 'generativelanguage.googleapis.com')) {
                $body = $request->data();
                if (($body['response_format']['type'] ?? null) === 'image') {
                    return Http::response(['error' => ['message' => 'limit: 0']], 429);
                }

                return Http::response([
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [['type' => 'text', 'text' => $articleJson]],
                    ]],
                ], 200);
            }

            return Http::response([], 500);
        });

        $this->artisan('articles:generate-trends', ['--topic' => 'Uji Fallback Kosong', '--sync' => true])
            ->expectsOutputToContain('fallback Cloudflare Workers AI belum dikonfigurasi')
            ->assertFailed();

        $this->assertSame(0, Article::withTrashed()->count());
        $this->assertSame([], Storage::disk(Article::STORAGE_DISK)->allFiles(Article::STORAGE_DIRECTORY));
        $this->assertSame([], Storage::disk(Article::STORAGE_DISK)->allFiles(Article::INLINE_IMAGE_DIRECTORY));
    }

    public function test_default_command_dispatches_staggered_jobs_to_ai_articles_queue(): void
    {
        Queue::fake();

        Http::fake([
            'trends.google.com/*' => Http::response($this->sampleTrendsRss([
                'Harga Emas Antam',
                'Timnas Futsal Indonesia',
                'Peluncuran Satelit Telkom',
            ]), 200),
        ]);

        $this->artisan('articles:generate-trends', ['--limit' => 3])
            ->expectsOutputToContain('3 job pembuatan artikel tren telah dimasukkan ke antrean ai-articles.')
            ->assertSuccessful();

        Queue::assertPushedOn('ai-articles', GenerateTrendArticleJob::class);
        Queue::assertPushed(GenerateTrendArticleJob::class, 3);
    }

    public function test_rejects_limit_outside_one_to_ten(): void
    {
        $this->artisan('articles:generate-trends', ['--limit' => 11])
            ->expectsOutputToContain('antara 1 sampai 10')
            ->assertFailed();
    }

    public function test_creates_new_category_when_suggested_category_does_not_exist(): void
    {
        $this->seed(RolePermissionSeeder::class);
        User::factory()->admin()->create();
        Category::factory()->create(['name' => 'Teknologi', 'slug' => 'teknologi', 'is_active' => true]);

        $coverJpeg = $this->makeFakeJpeg(160, 90, 10, 60, 90);
        $inlineJpeg = $this->makeFakeJpeg(120, 90, 80, 30, 50);
        $articleJson = $this->sampleArticleJson('Peluncuran Mobil Listrik Terbaru', 'otomotif modern');

        $call = 0;

        Http::fake(function () use (&$call, $articleJson, $coverJpeg, $inlineJpeg) {
            $call++;

            if ($call === 1) {
                return Http::response([
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [['type' => 'text', 'text' => $articleJson]],
                    ]],
                ], 200);
            }

            $bytes = $call === 2 ? $coverJpeg : $inlineJpeg;

            return Http::response([
                'steps' => [[
                    'type' => 'model_output',
                    'content' => [['type' => 'image', 'mime_type' => 'image/jpeg', 'data' => base64_encode($bytes)]],
                ]],
            ], 200);
        });

        $this->artisan('articles:generate-trends', ['--topic' => 'Mobil Listrik Terbaru', '--sync' => true])
            ->assertSuccessful();

        $createdCategory = Category::query()->where('slug', 'otomotif-modern')->firstOrFail();
        $this->assertSame('Otomotif Modern', $createdCategory->name);
        $this->assertTrue($createdCategory->is_active);

        $article = Article::query()->where('ai_trend_topic', 'Mobil Listrik Terbaru')->firstOrFail();
        $this->assertTrue($article->categories->contains('id', $createdCategory->id));
    }

    public function test_reuses_existing_category_case_insensitively(): void
    {
        $this->seed(RolePermissionSeeder::class);
        User::factory()->admin()->create();
        $existingCategory = Category::factory()->create(['name' => 'Teknologi', 'slug' => 'teknologi', 'is_active' => true]);

        $coverJpeg = $this->makeFakeJpeg(160, 90, 15, 35, 75);
        $inlineJpeg = $this->makeFakeJpeg(120, 90, 45, 75, 25);
        $articleJson = $this->sampleArticleJson('Pembaruan Chip Terbaru', 'teknologi');

        $call = 0;

        Http::fake(function () use (&$call, $articleJson, $coverJpeg, $inlineJpeg) {
            $call++;

            if ($call === 1) {
                return Http::response([
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [['type' => 'text', 'text' => $articleJson]],
                    ]],
                ], 200);
            }

            $bytes = $call === 2 ? $coverJpeg : $inlineJpeg;

            return Http::response([
                'steps' => [[
                    'type' => 'model_output',
                    'content' => [['type' => 'image', 'mime_type' => 'image/jpeg', 'data' => base64_encode($bytes)]],
                ]],
            ], 200);
        });

        $this->artisan('articles:generate-trends', ['--topic' => 'Chip Baru', '--sync' => true])
            ->assertSuccessful();

        $this->assertSame(1, Category::query()->count());
        $article = Article::query()->where('ai_trend_topic', 'Chip Baru')->firstOrFail();
        $this->assertTrue($article->categories->contains('id', $existingCategory->id));
    }

    public function test_creates_default_umum_category_when_table_is_empty_and_ai_returns_blank_category(): void
    {
        $this->seed(RolePermissionSeeder::class);
        User::factory()->admin()->create();
        $this->assertSame(0, Category::query()->count());

        $coverJpeg = $this->makeFakeJpeg(160, 90, 15, 35, 75);
        $inlineJpeg = $this->makeFakeJpeg(120, 90, 45, 75, 25);
        $emptyCategoryJson = $this->sampleArticleJson('Berita Nasional Hari Ini', '');

        $call = 0;

        Http::fake(function () use (&$call, $emptyCategoryJson, $coverJpeg, $inlineJpeg) {
            $call++;

            if ($call === 1) {
                return Http::response([
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [['type' => 'text', 'text' => $emptyCategoryJson]],
                    ]],
                ], 200);
            }

            $bytes = $call === 2 ? $coverJpeg : $inlineJpeg;

            return Http::response([
                'steps' => [[
                    'type' => 'model_output',
                    'content' => [['type' => 'image', 'mime_type' => 'image/jpeg', 'data' => base64_encode($bytes)]],
                ]],
            ], 200);
        });

        $this->artisan('articles:generate-trends', ['--topic' => 'Berita Nasional', '--sync' => true])
            ->assertSuccessful();

        $defaultCategory = Category::query()->where('slug', 'umum')->firstOrFail();
        $this->assertSame('Umum', $defaultCategory->name);
        $this->assertTrue($defaultCategory->is_active);
        $article = Article::query()->where('ai_trend_topic', 'Berita Nasional')->firstOrFail();
        $this->assertTrue($article->categories->contains('id', $defaultCategory->id));
    }

    public function test_ai_generation_errors_are_logged_to_daily_article_ai_generate_channel(): void
    {
        $channelConfig = config('logging.channels.article_ai_generate');
        $this->assertIsArray($channelConfig);
        $this->assertSame('daily', $channelConfig['driver']);
        $this->assertStringEndsWith('storage/logs/article_ai_generate.log', str_replace('\\', '/', $channelConfig['path']));

        $logger = Log::channel('article_ai_generate');
        $channelSpy = \Mockery::spy($logger);

        Log::shouldReceive('channel')
            ->once()
            ->with('article_ai_generate')
            ->andReturn($channelSpy);

        Log::shouldReceive('error')->never();
        Log::shouldReceive('warning')->never();

        Http::fake([
            'generativelanguage.googleapis.com/*' => static fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
        ]);

        $this->artisan('articles:generate-trends', ['--topic' => 'Timeout Test', '--sync' => true])
            ->expectsOutputToContain('cURL error 28')
            ->assertFailed();

        $channelSpy->shouldHaveReceived('warning')
            ->once()
            ->withArgs(static function (string $message, array $context): bool {
                return $message === 'AI trend article generation failed.'
                    && ($context['topic'] ?? null) === 'Timeout Test'
                    && str_contains((string) ($context['error'] ?? ''), 'cURL error 28');
            });
    }

    public function test_rotates_through_backup_gemini_api_keys_and_sends_telegram_success_notification(): void
    {
        $channelSpy = \Mockery::spy(Log::channel('article_ai_generate'));
        Log::shouldReceive('channel')->with('article_ai_generate')->andReturn($channelSpy);

        $this->seed(RolePermissionSeeder::class);
        User::factory()->admin()->create();
        Category::factory()->create(['name' => 'Teknologi', 'is_active' => true]);

        config([
            'app.env' => 'production',
            'services.gemini.api_keys' => ['key-1', 'key-2', 'key-3'],
            'services.telegram.enabled' => true,
            'services.telegram.bot_token' => 'tg-test-token',
            'services.telegram.chat_id' => '999888777',
        ]);

        $articleJson = $this->sampleArticleJson('Backup Key Berhasil', 'Teknologi');
        $coverJpeg = $this->makeFakeJpeg(160, 90, 20, 60, 100);
        $inlineJpeg = $this->makeFakeJpeg(120, 90, 60, 100, 40);

        $triedTextKeys = [];
        $imageCalls = 0;
        $telegramMessages = [];

        Http::fake(function (Request $request) use (
            &$triedTextKeys,
            &$imageCalls,
            &$telegramMessages,
            $articleJson,
            $coverJpeg,
            $inlineJpeg,
        ) {
            if (str_contains($request->url(), 'api.telegram.org')) {
                $this->assertStringContainsString('/bottg-test-token/sendMessage', $request->url());
                $telegramMessages[] = $request->data();

                return Http::response(['ok' => true], 200);
            }

            $key = $request->header('x-goog-api-key')[0] ?? '';
            $body = $request->data();

            if (($body['response_format']['type'] ?? null) === 'image') {
                $imageCalls++;
                $bytes = $imageCalls === 1 ? $coverJpeg : $inlineJpeg;

                return Http::response([
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [['type' => 'image', 'mime_type' => 'image/jpeg', 'data' => base64_encode($bytes)]],
                    ]],
                ], 200);
            }

            $triedTextKeys[] = $key;

            if ($key === 'key-1') {
                return Http::response(['error' => ['message' => 'Quota exceeded']], 429);
            }

            if ($key === 'key-2') {
                throw new ConnectionException('cURL error 28: timeout');
            }

            return Http::response([
                'steps' => [[
                    'type' => 'model_output',
                    'content' => [['type' => 'text', 'text' => $articleJson]],
                ]],
            ], 200);
        });

        $this->artisan('articles:generate-trends', ['--topic' => 'Uji Rotasi Key', '--sync' => true])
            ->expectsOutputToContain('Backup Key Berhasil')
            ->assertSuccessful();

        $this->assertSame(['key-1', 'key-2', 'key-3'], $triedTextKeys);
        $this->assertCount(1, $telegramMessages);
        $this->assertSame('999888777', $telegramMessages[0]['chat_id']);
        $this->assertStringContainsString('Artikel AI Berhasil Dibuat', $telegramMessages[0]['text']);
        $this->assertStringContainsString('<b>Environment:</b> Live Server', $telegramMessages[0]['text']);
        $this->assertStringContainsString('Backup Key Berhasil', $telegramMessages[0]['text']);
        $this->assertStringNotContainsString('key-1', $telegramMessages[0]['text']);
        $this->assertStringNotContainsString('key-3', $telegramMessages[0]['text']);
    }

    public function test_sends_telegram_failure_notification_when_all_six_gemini_keys_fail(): void
    {
        $channelSpy = \Mockery::spy(Log::channel('article_ai_generate'));
        Log::shouldReceive('channel')->with('article_ai_generate')->andReturn($channelSpy);

        config([
            'app.env' => 'local',
            'services.gemini.api_keys' => ['k-1', 'k-2', 'k-3', 'k-4', 'k-5', 'k-6'],
            'services.telegram.enabled' => true,
            'services.telegram.bot_token' => 'tg-test-token',
            'services.telegram.chat_id' => '999888777',
        ]);

        $triedKeys = [];
        $telegramMessages = [];

        Http::fake(function (Request $request) use (&$triedKeys, &$telegramMessages) {
            if (str_contains($request->url(), 'api.telegram.org')) {
                $telegramMessages[] = $request->data();

                return Http::response(['ok' => true], 200);
            }

            $triedKeys[] = $request->header('x-goog-api-key')[0] ?? '';

            return Http::response(['error' => ['message' => 'Quota exceeded']], 429);
        });

        $this->artisan('articles:generate-trends', ['--topic' => 'Semua Key Gagal', '--sync' => true])
            ->expectsOutputToContain('Semua 6 API key Gemini gagal')
            ->assertFailed();

        $this->assertSame(['k-1', 'k-2', 'k-3', 'k-4', 'k-5', 'k-6'], $triedKeys);
        $this->assertCount(1, $telegramMessages);
        $this->assertStringContainsString('Gagal Membuat Artikel AI', $telegramMessages[0]['text']);
        $this->assertStringContainsString('<b>Environment:</b> Local', $telegramMessages[0]['text']);
        $this->assertStringContainsString('Semua 6 API key Gemini gagal', $telegramMessages[0]['text']);
        $this->assertStringNotContainsString('k-1', $telegramMessages[0]['text']);
        $this->assertStringNotContainsString('k-6', $telegramMessages[0]['text']);
    }

    public function test_trends_filters_last_24h_sorts_by_news_and_traffic_and_deduplicates_similar_topics(): void
    {
        $freshDate = now()->subHours(2)->toRfc2822String();
        $staleDate = now()->subHours(30)->toRfc2822String();

        $rss = <<<XML
        <?xml version="1.0" encoding="UTF-8"?>
        <rss version="2.0" xmlns:ht="https://trends.google.com/trending/rss">
            <channel>
                <title>Daily Search Trends</title>
                <item>
                    <title>Topik Lama Kemarin</title>
                    <ht:approx_traffic>500K+</ht:approx_traffic>
                    <pubDate>{$staleDate}</pubDate>
                    <ht:news_item>
                        <ht:news_item_title>Berita Lama</ht:news_item_title>
                        <ht:news_item_url>https://example.org/lama</ht:news_item_url>
                        <ht:news_item_source>Detik</ht:news_item_source>
                    </ht:news_item>
                </item>
                <item>
                    <title>gempa tanpa berita</title>
                    <ht:approx_traffic>10000+</ht:approx_traffic>
                    <pubDate>{$freshDate}</pubDate>
                </item>
                <item>
                    <title>gempa bali</title>
                    <ht:approx_traffic>50000+</ht:approx_traffic>
                    <pubDate>{$freshDate}</pubDate>
                    <ht:news_item>
                        <ht:news_item_title>Gempa M 4,6 Guncang Bali</ht:news_item_title>
                        <ht:news_item_url>https://example.org/gempa-bali-1?utm=rss</ht:news_item_url>
                        <ht:news_item_source>Kompas</ht:news_item_source>
                    </ht:news_item>
                </item>
                <item>
                    <title>gempa pagi ini</title>
                    <ht:approx_traffic>2000+</ht:approx_traffic>
                    <pubDate>{$freshDate}</pubDate>
                    <ht:news_item>
                        <ht:news_item_title>Gempa Pagi</ht:news_item_title>
                        <ht:news_item_url>https://example.org/gempa-bali-2</ht:news_item_url>
                        <ht:news_item_source>Tempo</ht:news_item_source>
                    </ht:news_item>
                </item>
                <item>
                    <title>bmkg bali</title>
                    <ht:approx_traffic>1000+</ht:approx_traffic>
                    <pubDate>{$freshDate}</pubDate>
                    <ht:news_item>
                        <ht:news_item_title>Info BMKG</ht:news_item_title>
                        <ht:news_item_url>https://example.org/gempa-bali-1</ht:news_item_url>
                        <ht:news_item_source>Kompas</ht:news_item_source>
                    </ht:news_item>
                </item>
                <item>
                    <title>Timnas Futsal Indonesia</title>
                    <ht:approx_traffic>20K+</ht:approx_traffic>
                    <pubDate>{$freshDate}</pubDate>
                    <ht:news_item>
                        <ht:news_item_title>Timnas Futsal Menang Besar</ht:news_item_title>
                        <ht:news_item_url>https://example.org/futsal</ht:news_item_url>
                        <ht:news_item_source>CNN Indonesia</ht:news_item_source>
                    </ht:news_item>
                </item>
                <item>
                    <title>Harga Emas Antam</title>
                    <ht:approx_traffic>2000+</ht:approx_traffic>
                    <pubDate>{$freshDate}</pubDate>
                    <ht:news_item>
                        <ht:news_item_title>Harga Emas Naik</ht:news_item_title>
                        <ht:news_item_url>https://example.org/emas</ht:news_item_url>
                        <ht:news_item_source>Kontan</ht:news_item_source>
                    </ht:news_item>
                </item>
            </channel>
        </rss>
        XML;

        Http::fake([
            'trends.google.com/*' => Http::response($rss, 200),
        ]);

        $topics = app(GoogleTrendsContract::class)->fetchFreshTopics(5);
        $titles = array_column($topics, 'title');

        $this->assertSame([
            'gempa bali',
            'Timnas Futsal Indonesia',
            'Harga Emas Antam',
        ], $titles);
    }

    /**
     * @param  list<string>  $titles
     */
    private function sampleTrendsRss(array $titles): string
    {
        $items = '';
        $pubDate = now()->subHours(2)->toRfc2822String();

        foreach ($titles as $index => $title) {
            $safeTitle = htmlspecialchars($title, ENT_XML1);
            $items .= <<<XML
            <item>
                <title>{$safeTitle}</title>
                <ht:approx_traffic>50000+</ht:approx_traffic>
                <pubDate>{$pubDate}</pubDate>
                <ht:news_item>
                    <ht:news_item_title>Berita terkait {$safeTitle}</ht:news_item_title>
                    <ht:news_item_url>https://example.org/berita-{$index}</ht:news_item_url>
                    <ht:news_item_source>Kompas</ht:news_item_source>
                </ht:news_item>
            </item>
            XML;
        }

        return <<<XML
        <?xml version="1.0" encoding="UTF-8"?>
        <rss version="2.0" xmlns:ht="https://trends.google.com/trending/rss">
            <channel>
                <title>Daily Search Trends</title>
                {$items}
            </channel>
        </rss>
        XML;
    }

    private function sampleArticleJson(string $title, string $category): string
    {
        return (string) json_encode([
            'title' => $title,
            'slug' => Str::slug($title),
            'category' => $category,
            'excerpt' => 'Ringkasan berita trending Indonesia hari ini.',
            'content_markdown' => "# Judul Tidak Boleh H1\n\nParagraf pembuka informatif berdasarkan berita terbaru.\n\n## Poin Penting\n\n- Poin pertama yang faktual.\n- Poin kedua yang relevan.\n\n{{INLINE_IMAGE_1}}\n\n## Dampak dan Konteks\n\nParagraf penjelasan tambahan yang netral dan faktual.\n\n## Pertanyaan Umum\n\n### Apa inti dari berita ini?\n\nPenjelasan ringkas dan faktual.",
            'featured_image_alt' => 'Foto ilustrasi editorial '.$title,
            'featured_image_caption' => 'Ilustrasi berita trending hari ini.',
            'cover_prompt' => 'Editorial wide photograph representing Indonesian news topic, daylight, no text, no watermark',
            'inline_image_alt' => 'Gambar pendukung '.$title,
            'inline_image_caption' => 'Suasana pendukung terkait topik.',
            'inline_image_prompt' => 'Documentary photo supporting news article, natural colors, no text, no watermark',
            'tags' => ['Trending', 'Indonesia', 'Berita'],
            'meta_title' => $title,
            'meta_description' => 'Laporan lengkap mengenai '.$title.' di Indonesia.',
            'sources' => [
                ['title' => 'Portal Resmi', 'url' => 'https://example.org/portal-resmi'],
                ['title' => 'Bad Scheme', 'url' => 'javascript:alert(1)'],
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    private function makeFakeJpeg(int $width, int $height, int $red, int $green, int $blue): string
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, $red, $green, $blue);
        imagefill($image, 0, 0, $color);

        ob_start();
        imagejpeg($image, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return is_string($bytes) ? $bytes : '';
    }
}
