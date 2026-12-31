<?php

namespace App\Services\AiArticle;

use App\Enums\ArticleStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use App\Services\Article\ArticleContract;
use App\Services\Article\ArticleServices;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class AiArticleServices implements AiArticleContract
{
    private const INLINE_IMAGE_PLACEHOLDER = '{{INLINE_IMAGE_1}}';

    public function __construct(
        private readonly ArticleContract $articleService,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function generateFromTrendTopic(array $topic, ?User $author = null): array
    {
        $trendTitle = trim((string) ($topic['title'] ?? ''));

        if ($trendTitle === '') {
            throw new InvalidArgumentException('Topik Google Trends tidak boleh kosong.');
        }

        $geminiConfig = $this->resolveGeminiConfig();
        $cloudflareConfig = $this->resolveCloudflareConfig();
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $categoryNames = $categories->pluck('name')->values()->all();
        $newsItems = is_array($topic['news_items'] ?? null) ? $topic['news_items'] : [];

        // 1. Generate original grounded Indonesian article + image prompts via Gemini.
        $generated = $this->generateArticlePayload(
            $geminiConfig,
            $trendTitle,
            $categoryNames,
            $newsItems,
        );

        // 2. Generate cover (16:9) & inline image (4:3): try Gemini first, automatically fall back to Cloudflare.
        $coverStored = null;
        $inlineStored = null;
        $usedProviders = [];
        $preferCloudflare = false;

        try {
            $coverResult = $this->generateAndStoreImageWithFallback(
                geminiConfig: $geminiConfig,
                cloudflareConfig: $cloudflareConfig,
                prompt: $generated['cover_prompt'],
                aspectRatio: '16:9',
                directory: Article::STORAGE_DIRECTORY,
                prefix: 'cover',
                purpose: 'cover',
                skipGemini: $preferCloudflare,
            );
            $coverStored = $coverResult['stored'];
            $usedProviders[] = $coverResult['provider'];

            if ($coverResult['provider'] === 'cloudflare') {
                // Skip retrying Gemini for inline when cover already had to fall back.
                $preferCloudflare = true;
            }

            $inlineResult = $this->generateAndStoreImageWithFallback(
                geminiConfig: $geminiConfig,
                cloudflareConfig: $cloudflareConfig,
                prompt: $generated['inline_image_prompt'],
                aspectRatio: '4:3',
                directory: Article::INLINE_IMAGE_DIRECTORY,
                prefix: 'inline',
                purpose: 'inline',
                skipGemini: $preferCloudflare,
            );
            $inlineStored = $inlineResult['stored'];
            $usedProviders[] = $inlineResult['provider'];

            $imageProvider = implode('+', array_values(array_unique($usedProviders)));

            $finalContent = $this->assembleFinalMarkdown(
                $generated['content_markdown'],
                $inlineStored['filename'],
                $generated['inline_image_alt'],
                $generated['inline_image_caption'],
                $generated['sources'],
            );

            $resolvedAuthor = $this->resolveAuthor($author);
            $slug = $this->generateUniqueSlug($generated['slug'] !== '' ? $generated['slug'] : $generated['title']);

            $article = DB::transaction(function () use (
                $resolvedAuthor,
                $trendTitle,
                $generated,
                $slug,
                $finalContent,
                $coverStored,
                $imageProvider,
            ): Article {
                $category = $this->resolveOrCreateCategory($generated['category']);

                $created = Article::query()->create([
                    'author_id' => $resolvedAuthor?->id,
                    'title' => $generated['title'],
                    'slug' => $slug,
                    'excerpt' => $generated['excerpt'],
                    'content' => $finalContent,
                    'featured_image_path' => $coverStored['path'],
                    'featured_image_alt' => $generated['featured_image_alt'],
                    'featured_image_caption' => $generated['featured_image_caption'],
                    'status' => ArticleStatus::PendingReview,
                    'is_featured' => false,
                    'allow_comments' => true,
                    'is_ai_generated' => true,
                    'ai_trend_topic' => Str::limit($trendTitle, 200, ''),
                    'ai_image_provider' => $imageProvider,
                    'ai_generated_at' => now(),
                    'ai_sources' => $generated['sources'] !== [] ? $generated['sources'] : null,
                    'tags' => $generated['tags'] !== [] ? $generated['tags'] : null,
                    'reading_time_minutes' => Article::estimateReadingTime($finalContent),
                    'meta_title' => $generated['meta_title'],
                    'meta_description' => $generated['meta_description'],
                    'published_at' => null,
                ]);

                $created->categories()->sync([$category->id]);

                activity('articles')
                    ->performedOn($created)
                    ->event('ai_trend_generated')
                    ->withChanges([
                        'attributes' => [
                            'status' => ArticleStatus::PendingReview->value,
                            'is_ai_generated' => true,
                            'ai_trend_topic' => Str::limit($trendTitle, 200, ''),
                            'ai_image_provider' => $imageProvider,
                            'sources_count' => count($generated['sources']),
                        ],
                    ])
                    ->log("Generated trending article '{$created->title}' from topic '{$trendTitle}' using AI.");

                return $created->refresh()->load(['author', 'categories']);
            });
        } catch (Throwable $exception) {
            $this->cleanupNewFiles($coverStored['path'] ?? null, $inlineStored['filename'] ?? null);

            throw $exception;
        }

        return [
            'article' => $article,
            'cover_filename' => $coverStored['filename'],
            'inline_filename' => $inlineStored['filename'],
            'image_provider' => $imageProvider,
            'sources_count' => count($generated['sources']),
        ];
    }

    /**
     * Validate and return active Gemini configuration with ordered backup API keys (1..6).
     *
     * @return array{
     *     enabled: bool,
     *     api_keys: list<array{label: string, value: string}>,
     *     base_url: string,
     *     api_revision: string,
     *     model: string,
     *     image_model: string,
     *     thinking_level: string,
     *     use_search_grounding: bool,
     *     timeout: int,
     * }
     */
    private function resolveGeminiConfig(): array
    {
        $enabled = (bool) config('services.gemini.enabled', true);

        if (! $enabled) {
            throw new InvalidArgumentException('Integrasi Gemini AI sedang dinonaktifkan (GEMINI_ENABLED=false).');
        }

        $apiKeys = $this->resolveGeminiApiKeys();

        if ($apiKeys === []) {
            throw new InvalidArgumentException('GEMINI_API_KEY belum diisi di file .env.');
        }

        return [
            'enabled' => true,
            'api_keys' => $apiKeys,
            'base_url' => rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/'),
            'api_revision' => trim((string) config('services.gemini.api_revision', '2026-05-20')),
            'model' => trim((string) config('services.gemini.model', 'gemini-3.6-flash')),
            'image_model' => trim((string) config('services.gemini.image_model', 'gemini-nano-banana-2.1')),
            'thinking_level' => trim((string) config('services.gemini.thinking_level', 'low')),
            'use_search_grounding' => (bool) config('services.gemini.use_search_grounding', true),
            'timeout' => max(15, (int) config('services.gemini.timeout', 120)),
        ];
    }

    /**
     * Collect ordered, deduplicated Gemini API keys from GEMINI_API_KEY through GEMINI_API_KEY6.
     *
     * @return list<array{label: string, value: string}>
     */
    private function resolveGeminiApiKeys(): array
    {
        $configuredKeys = config('services.gemini.api_keys');
        $rawList = [];

        if (is_array($configuredKeys) && $configuredKeys !== []) {
            foreach (array_values($configuredKeys) as $index => $key) {
                $label = $index === 0 ? 'GEMINI_API_KEY' : 'GEMINI_API_KEY'.($index + 1);
                $rawList[] = ['label' => $label, 'value' => trim((string) $key)];
            }
        } else {
            $primary = trim((string) config('services.gemini.api_key', ''));
            if ($primary !== '') {
                $rawList[] = ['label' => 'GEMINI_API_KEY', 'value' => $primary];
            }
        }

        $unique = [];
        $seen = [];

        foreach ($rawList as $entry) {
            if ($entry['value'] === '' || isset($seen[$entry['value']])) {
                continue;
            }

            $seen[$entry['value']] = true;
            $unique[] = $entry;
        }

        return $unique;
    }

    /**
     * Return Cloudflare Workers AI fallback configuration.
     *
     * @return array{
     *     enabled: bool,
     *     account_id: string,
     *     api_token: string,
     *     image_model: string,
     *     steps: int,
     *     timeout: int,
     * }
     */
    private function resolveCloudflareConfig(): array
    {
        return [
            'enabled' => (bool) config('services.cloudflare_ai.enabled', true),
            'account_id' => trim((string) config('services.cloudflare_ai.account_id', '')),
            'api_token' => trim((string) config('services.cloudflare_ai.api_token', '')),
            'image_model' => trim((string) config('services.cloudflare_ai.image_model', '@cf/black-forest-labs/flux-1-schnell')),
            'steps' => max(1, min(8, (int) config('services.cloudflare_ai.steps', 4))),
            'timeout' => max(15, (int) config('services.cloudflare_ai.timeout', 90)),
        ];
    }

    /**
     * Call Gemini Interactions API to write an original Indonesian article from a Google Trends topic.
     *
     * @param  array{
     *     api_keys: list<array{label: string, value: string}>,
     *     base_url: string,
     *     api_revision: string,
     *     model: string,
     *     thinking_level: string,
     *     use_search_grounding: bool,
     *     timeout: int,
     * }  $config
     * @param  list<string>  $categoryNames
     * @param  list<array{title: string, url: string, source: string}>  $newsItems
     * @return array{
     *     title: string,
     *     slug: string,
     *     category: string|null,
     *     excerpt: string,
     *     content_markdown: string,
     *     featured_image_alt: string,
     *     featured_image_caption: string|null,
     *     cover_prompt: string,
     *     inline_image_alt: string,
     *     inline_image_caption: string|null,
     *     inline_image_prompt: string,
     *     tags: list<string>,
     *     meta_title: string,
     *     meta_description: string,
     *     sources: list<array{title: string, url: string}>,
     * }
     */
    private function generateArticlePayload(
        array $config,
        string $trendTitle,
        array $categoryNames,
        array $newsItems,
    ): array {
        $categoriesText = $categoryNames !== [] ? implode(', ', $categoryNames) : 'Umum';
        $newsContext = $this->formatNewsContext($newsItems);
        $searchInstruction = $config['use_search_grounding']
            ? 'Gunakan pencarian web (Google Search) untuk memverifikasi fakta terbaru 24 jam terakhir dari sumber terpercaya dan sertakan URL sumber asli.'
            : 'Susun fakta berdasarkan konteks berita terkait di bawah tanpa mengarang URL fiktif.';

        $promptLines = [
            'Kamu adalah jurnalis senior dan spesialis SEO portal berita profesional berbahasa Indonesia.',
            "Tugas: Tulis artikel berita orisinal, mendalam, dan SEO-friendly tentang topik trending Indonesia berikut: \"{$trendTitle}\"",
            "Pilihan kategori yang sudah ada: {$categoriesText} (pilih yang paling cocok, atau usulkan 1 nama kategori baru yang singkat 1-3 kata jika belum ada yang sesuai)",
            $searchInstruction,
        ];

        if ($newsContext !== '') {
            $promptLines[] = '';
            $promptLines[] = 'Referensi berita terkait dari Google Trends:';
            $promptLines[] = $newsContext;
        }

        $promptLines = array_merge($promptLines, [
            '',
            'Aturan kualitas & SEO Google (wajib):',
            '1. Buat title menarik, faktual, bebas clickbait (ideal 50-75 karakter) dengan kata kunci utama topik di awal judul.',
            '2. Buat slug SEO pendek dalam huruf kecil pakai tanda hubung (3-7 kata kunci utama, tanpa kata sambung berlebihan).',
            '3. Gunakan Bahasa Indonesia baku, informatif, netral, dan mengalir alami (minimal 650-900 kata agar bernilai tinggi dan bukan konten tipis).',
            '4. Paragraf pembuka wajib memakai teknik piramida terbalik (menjawab 5W+1H secara ringkas) dan memuat kata kunci utama secara alami pada 100 kata pertama.',
            '5. Gunakan struktur heading Markdown yang rapi: ## (H2) dan ### (H3). DILARANG memakai # (H1) karena H1 sudah dipakai judul halaman, dan DILARANG memakai tag HTML mentah.',
            '6. Sertakan bagian "## Poin Penting" (bullet list 3-5 poin ringkas) dan bagian "## Pertanyaan Umum" (2-3 Q&A singkat relevan dengan intent pencarian Google).',
            '7. WAJIB menyisipkan placeholder tepat seperti ini di tengah isi artikel pada baris tersendiri: '.self::INLINE_IMAGE_PLACEHOLDER,
            '8. Jangan menyisipkan link gambar markdown lain atau data:/blob:.',
            '9. meta_title ideal 50-60 karakter (mengandung kata kunci utama di depan) dan meta_description ideal 140-155 karakter yang merangkum jawaban inti secara menarik.',
            '10. tags berisi 4-7 kata kunci spesifik berbahasa Indonesia (hindari tag terlalu umum seperti "berita" atau "artikel" saja).',
            '',
            'Aturan relevansi gambar AI (wajib):',
            '11. cover_prompt (bahasa Inggris, 40-70 kata): gambarkan adegan visual editorial utama yang SPESIFIK sesuai isi dan konteks Indonesia artikel ini (subjek utama, suasana, lokasi, objek konkret), komposisi 16:9 widescreen, pencahayaan alami, fokus tajam, TANPA teks, angka, logo, watermark, atau penggambaran wajah tokoh nyata yang menyesatkan.',
            '12. inline_image_prompt (bahasa Inggris, 40-70 kata): gambarkan sudut pandang pendukung yang BERBEDA namun berkaitan langsung dengan subtopik tepat di sekitar '.self::INLINE_IMAGE_PLACEHOLDER.', komposisi 4:3, gaya editorial fotografi realistis, TANPA teks, angka, logo, atau watermark.',
            '13. featured_image_alt dan inline_image_alt harus deskriptif, alami, relevan dengan gambar & topik (ramah SEO Google Images). Caption jujur diawali "Ilustrasi AI: ...".',
            '',
            '14. Kembalikan HANYA objek JSON valid (tanpa teks pembuka/penutup di luar JSON) dengan struktur:',
            '{',
            '  "title": "Judul berita menarik dan SEO-friendly",',
            '  "slug": "kata-kunci-utama-artikel",',
            '  "category": "Nama kategori paling relevan (gunakan yang ada bila cocok, atau nama baru singkat 1-3 kata)",',
            '  "excerpt": "Ringkasan 1-2 kalimat maks 250 karakter yang menjawab inti berita",',
            '  "content_markdown": "Isi artikel lengkap 650-900 kata dalam Markdown (tanpa H1) memuat ## Poin Penting, '.self::INLINE_IMAGE_PLACEHOLDER.', dan ## Pertanyaan Umum",',
            '  "featured_image_alt": "Alt text deskriptif & SEO gambar cover bahasa Indonesia (maks 180 karakter)",',
            '  "featured_image_caption": "Ilustrasi AI: caption singkat relevan dengan gambar cover (maks 220 karakter)",',
            '  "cover_prompt": "Specific English editorial photography prompt (40-70 words) anchored directly to the article main topic, Indonesian context, 16:9 wide framing, natural light, sharp focus, no text, no logos, no watermark",',
            '  "inline_image_alt": "Alt text deskriptif & SEO gambar konten bahasa Indonesia (maks 180 karakter)",',
            '  "inline_image_caption": "Ilustrasi AI: caption singkat relevan dengan gambar pendukung (maks 220 karakter)",',
            '  "inline_image_prompt": "Specific English editorial photography prompt (40-70 words) illustrating a distinct supporting detail from the middle section of the article, 4:3 framing, natural light, sharp focus, no text, no logos, no watermark",',
            '  "tags": ["kata kunci 1", "kata kunci 2", "kata kunci 3", "kata kunci 4"],',
            '  "meta_title": "Judul SEO 50-60 karakter",',
            '  "meta_description": "Deskripsi SEO 140-155 karakter yang menarik diklik",',
            '  "sources": [{"title": "Nama Sumber", "url": "https://..."}]',
            '}',
        ]);

        $body = [
            'model' => $config['model'],
            'input' => implode("\n", $promptLines),
        ];

        $thinkingLevel = Str::lower($config['thinking_level']);
        if (in_array($thinkingLevel, ['minimal', 'low', 'medium', 'high', 'xhigh'], true)) {
            $body['generation_config'] = [
                'thinking_level' => $thinkingLevel,
            ];
        }

        if ($config['use_search_grounding']) {
            $body['tools'] = [
                ['type' => 'google_search'],
            ];
        }

        $response = $this->postGeminiInteraction($config, $body, 'penulisan artikel');
        $payload = $response->json();

        if (! is_array($payload)) {
            throw new InvalidArgumentException('Respons Gemini untuk penulisan artikel bukan JSON yang valid.');
        }

        $extracted = $this->extractGeminiTextAndCitations($payload);
        $decoded = $this->decodeArticleJson($extracted['text']);

        $articleTitle = $this->truncateAtWord(trim((string) ($decoded['title'] ?? $trendTitle)), 200);
        if ($articleTitle === '') {
            $articleTitle = $this->truncateAtWord($trendTitle, 200);
        }

        $rawSlug = trim((string) ($decoded['slug'] ?? ''));
        $seoSlug = Str::slug($rawSlug !== '' ? $rawSlug : $articleTitle);

        $contentMarkdown = trim((string) ($decoded['content_markdown'] ?? ''));

        if ($contentMarkdown === '') {
            throw new InvalidArgumentException('Gemini tidak mengembalikan konten artikel (content_markdown kosong).');
        }

        $excerpt = $this->truncateAtWord(trim((string) ($decoded['excerpt'] ?? '')), 260);
        if ($excerpt === '') {
            $excerpt = $this->truncateAtWord(trim(strip_tags(str_replace(self::INLINE_IMAGE_PLACEHOLDER, '', $contentMarkdown))), 220);
        }

        $coverPrompt = $this->enrichImagePrompt(
            trim((string) ($decoded['cover_prompt'] ?? '')),
            $articleTitle,
            $excerpt,
            '16:9 widescreen editorial cover photo',
        );

        $inlinePrompt = $this->enrichImagePrompt(
            trim((string) ($decoded['inline_image_prompt'] ?? '')),
            $articleTitle,
            $this->extractContextAroundPlaceholder($contentMarkdown),
            '4:3 documentary supporting editorial photo',
        );

        $rssSources = array_map(
            static fn (array $item): array => [
                'title' => trim($item['source'].' - '.$item['title'], ' -'),
                'url' => $item['url'],
            ],
            $newsItems,
        );

        $sources = $this->mergeSafeSources(
            $extracted['citations'],
            is_array($decoded['sources'] ?? null) ? $decoded['sources'] : [],
            $rssSources,
        );

        $featuredAlt = $this->truncateAtWord(trim((string) ($decoded['featured_image_alt'] ?? $articleTitle)), 190);
        $featuredCaption = $this->normalizeIllustrationCaption(
            trim((string) ($decoded['featured_image_caption'] ?? '')),
            $articleTitle,
        );

        $inlineAlt = $this->truncateAtWord(trim((string) ($decoded['inline_image_alt'] ?? 'Ilustrasi '.$articleTitle)), 190);
        $inlineCaption = $this->normalizeIllustrationCaption(
            trim((string) ($decoded['inline_image_caption'] ?? '')),
            'Gambaran pendukung '.$articleTitle,
        );

        $tags = $this->normalizeTags(is_array($decoded['tags'] ?? null) ? $decoded['tags'] : []);
        $metaTitle = $this->truncateAtWord(trim((string) ($decoded['meta_title'] ?? $articleTitle)), 160);
        $metaDescription = $this->truncateAtWord(trim((string) ($decoded['meta_description'] ?? $excerpt)), 160);
        $categoryRaw = trim((string) ($decoded['category'] ?? ''));

        return [
            'title' => $articleTitle,
            'slug' => $seoSlug,
            'category' => $categoryRaw !== '' ? $categoryRaw : null,
            'excerpt' => $excerpt,
            'content_markdown' => $contentMarkdown,
            'featured_image_alt' => $featuredAlt,
            'featured_image_caption' => $featuredCaption,
            'cover_prompt' => $coverPrompt,
            'inline_image_alt' => $inlineAlt,
            'inline_image_caption' => $inlineCaption,
            'inline_image_prompt' => $inlinePrompt,
            'tags' => $tags,
            'meta_title' => $metaTitle !== '' ? $metaTitle : $this->truncateAtWord($articleTitle, 160),
            'meta_description' => $metaDescription !== '' ? $metaDescription : $this->truncateAtWord($excerpt, 160),
            'sources' => $sources,
        ];
    }

    /**
     * Try generating and storing an image with Gemini first, automatically falling back to Cloudflare Workers AI on failure.
     *
     * @param  array{
     *     api_keys: list<array{label: string, value: string}>,
     *     base_url: string,
     *     api_revision: string,
     *     image_model: string,
     *     timeout: int,
     * }  $geminiConfig
     * @param  array{
     *     enabled: bool,
     *     account_id: string,
     *     api_token: string,
     *     image_model: string,
     *     steps: int,
     *     timeout: int,
     * }  $cloudflareConfig
     * @return array{stored: array{filename: string, path: string}, provider: string}
     */
    private function generateAndStoreImageWithFallback(
        array $geminiConfig,
        array $cloudflareConfig,
        string $prompt,
        string $aspectRatio,
        string $directory,
        string $prefix,
        string $purpose,
        bool $skipGemini = false,
    ): array {
        $geminiError = null;

        if (! $skipGemini) {
            try {
                $geminiBytes = $this->generateImageWithGemini($geminiConfig, $prompt, $aspectRatio, $purpose);
                $stored = $this->articleService->storeImageBytes($geminiBytes, $directory, $prefix);

                return [
                    'stored' => $stored,
                    'provider' => 'gemini',
                ];
            } catch (Throwable $exception) {
                $geminiError = $exception->getMessage();

                Log::channel('article_ai_generate')->warning('Gemini image generation failed; attempting Cloudflare Workers AI fallback.', [
                    'purpose' => $purpose,
                    'error' => Str::limit($geminiError, 500),
                ]);
            }
        }

        if (! $cloudflareConfig['enabled'] || $cloudflareConfig['account_id'] === '' || $cloudflareConfig['api_token'] === '') {
            $reason = $geminiError !== null
                ? "Gemini gagal ({$geminiError}) dan fallback Cloudflare Workers AI belum dikonfigurasi (CLOUDFLARE_ACCOUNT_ID / CLOUDFLARE_AI_TOKEN)."
                : 'Fallback Cloudflare Workers AI belum dikonfigurasi (CLOUDFLARE_ACCOUNT_ID / CLOUDFLARE_AI_TOKEN).';

            throw new InvalidArgumentException("Pembuatan gambar {$purpose} gagal: {$reason}");
        }

        try {
            $cfBytes = $this->generateImageWithCloudflare($cloudflareConfig, $prompt, $purpose);
            $stored = $this->articleService->storeImageBytes($cfBytes, $directory, $prefix);

            return [
                'stored' => $stored,
                'provider' => 'cloudflare',
            ];
        } catch (Throwable $exception) {
            $cfError = $exception->getMessage();
            $prefixMsg = $geminiError !== null
                ? "Gemini gagal ({$geminiError}); Cloudflare juga gagal ({$cfError})."
                : "Cloudflare gagal ({$cfError}).";

            throw new InvalidArgumentException("Pembuatan gambar {$purpose} gagal: {$prefixMsg}");
        }
    }

    /**
     * Call Gemini Interactions API to generate a JPEG image.
     *
     * @param  array{
     *     api_keys: list<array{label: string, value: string}>,
     *     base_url: string,
     *     api_revision: string,
     *     image_model: string,
     *     timeout: int,
     * }  $config
     */
    private function generateImageWithGemini(array $config, string $prompt, string $aspectRatio, string $purpose): string
    {
        $response = $this->postGeminiInteraction($config, [
            'model' => $config['image_model'],
            'input' => $prompt,
            'response_format' => [
                'type' => 'image',
                'mime_type' => 'image/jpeg',
                'aspect_ratio' => $aspectRatio,
                'image_size' => '1K',
            ],
        ], "pembuatan gambar {$purpose}");

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new InvalidArgumentException("Respons Gemini untuk gambar {$purpose} bukan JSON yang valid.");
        }

        $base64Data = $this->extractGeminiImageBase64($payload);

        if ($base64Data === null) {
            throw new InvalidArgumentException("Gemini tidak mengembalikan data gambar untuk {$purpose} (GEMINI_IMAGE_MODEL={$config['image_model']}).");
        }

        $decodedBytes = base64_decode($base64Data, true);

        if (! is_string($decodedBytes) || $decodedBytes === '') {
            throw new InvalidArgumentException("Data base64 gambar {$purpose} dari Gemini tidak valid.");
        }

        return $decodedBytes;
    }

    /**
     * Call Cloudflare Workers AI REST API (e.g. FLUX.1-schnell) to generate an image.
     *
     * @param  array{
     *     account_id: string,
     *     api_token: string,
     *     image_model: string,
     *     steps: int,
     *     timeout: int,
     * }  $config
     */
    private function generateImageWithCloudflare(array $config, string $prompt, string $purpose): string
    {
        $endpoint = sprintf(
            'https://api.cloudflare.com/client/v4/accounts/%s/ai/run/%s',
            rawurlencode($config['account_id']),
            ltrim($config['image_model'], '/'),
        );

        $response = Http::withToken($config['api_token'])
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->connectTimeout(15)
            ->timeout($config['timeout'])
            ->post($endpoint, [
                'prompt' => Str::limit($prompt, 1900, ''),
                'steps' => $config['steps'],
            ]);

        if (! $response->successful()) {
            $errors = $response->json('errors');
            $detail = is_array($errors) && isset($errors[0]['message'])
                ? Str::limit((string) $errors[0]['message'], 200)
                : "HTTP {$response->status()}";

            throw new InvalidArgumentException("Cloudflare Workers AI gagal saat pembuatan gambar {$purpose} ({$detail}).");
        }

        $contentType = Str::lower((string) $response->header('Content-Type'));

        if (str_starts_with($contentType, 'image/')) {
            $rawBody = $response->body();
            if ($rawBody !== '') {
                return $rawBody;
            }
        }

        $base64Image = trim((string) ($response->json('result.image') ?? ''));

        if ($base64Image === '') {
            throw new InvalidArgumentException("Cloudflare Workers AI tidak mengembalikan data gambar untuk {$purpose}.");
        }

        $decodedBytes = base64_decode($base64Image, true);

        if (! is_string($decodedBytes) || $decodedBytes === '') {
            throw new InvalidArgumentException("Data base64 gambar {$purpose} dari Cloudflare tidak valid.");
        }

        return $decodedBytes;
    }

    /**
     * Perform a POST request to Gemini Interactions API, rotating across configured backup keys on failure.
     *
     * @param  array{api_keys: list<array{label: string, value: string}>, base_url: string, api_revision: string, timeout: int}  $config
     * @param  array<string, mixed>  $body
     */
    private function postGeminiInteraction(array $config, array $body, string $stageLabel): Response
    {
        $totalKeys = count($config['api_keys']);
        $lastError = 'Tidak ada API key Gemini yang aktif.';

        foreach ($config['api_keys'] as $index => $keyEntry) {
            $label = $keyEntry['label'];

            try {
                $response = Http::withHeaders([
                    'x-goog-api-key' => $keyEntry['value'],
                    'Content-Type' => 'application/json',
                    'Api-Revision' => $config['api_revision'],
                ])
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->connectTimeout(15)
                    ->timeout($config['timeout'])
                    ->post("{$config['base_url']}/interactions", $body);

                if ($response->successful()) {
                    if ($index > 0) {
                        Log::channel('article_ai_generate')->info('Gemini request succeeded using backup API key.', [
                            'stage' => $stageLabel,
                            'key_label' => $label,
                        ]);
                    }

                    return $response;
                }

                $status = $response->status();
                $apiMessage = trim((string) ($response->json('error.message') ?? ''));
                $shortDetail = $apiMessage !== '' ? Str::limit($apiMessage, 1000) : "HTTP {$status}";

                if ($status === 401 || $status === 403) {
                    $lastError = "Autentikasi Gemini gagal saat {$stageLabel} ({$shortDetail}).";
                } elseif ($status === 429 || stripos($apiMessage, 'quota') !== false || stripos($apiMessage, 'limit: 0') !== false) {
                    $lastError = "Kuota Gemini tidak tersedia/habis saat {$stageLabel} ({$shortDetail}).";
                } else {
                    $lastError = "Permintaan Gemini gagal saat {$stageLabel} (HTTP {$status}: {$shortDetail}).";
                }
            } catch (ConnectionException $exception) {
                $lastError = "Koneksi Gemini timeout/gagal saat {$stageLabel} (".Str::limit(str_replace($keyEntry['value'], '[REDACTED]', $exception->getMessage()), 300).').';
            }

            if ($index + 1 < $totalKeys) {
                Log::channel('article_ai_generate')->warning('Gemini API key failed; switching to next backup key.', [
                    'stage' => $stageLabel,
                    'failed_key_label' => $label,
                    'next_key_label' => $config['api_keys'][$index + 1]['label'],
                    'error' => Str::limit($lastError, 400),
                ]);
            }
        }

        if ($totalKeys > 1) {
            throw new InvalidArgumentException("Semua {$totalKeys} API key Gemini gagal saat {$stageLabel}. Error terakhir: {$lastError}");
        }

        throw new InvalidArgumentException($lastError);
    }

    /**
     * Extract model text output and URL citations from Gemini Interactions API `steps`.
     *
     * @param  array<string, mixed>  $payload
     * @return array{text: string, citations: list<array{title: string, url: string}>}
     */
    private function extractGeminiTextAndCitations(array $payload): array
    {
        $textParts = [];
        $citations = [];

        $steps = $payload['steps'] ?? [];

        if (is_array($steps)) {
            foreach ($steps as $step) {
                if (! is_array($step) || ($step['type'] ?? null) !== 'model_output') {
                    continue;
                }

                $contentBlocks = $step['content'] ?? [];
                if (! is_array($contentBlocks)) {
                    continue;
                }

                foreach ($contentBlocks as $block) {
                    if (! is_array($block) || ($block['type'] ?? null) !== 'text') {
                        continue;
                    }

                    $text = (string) ($block['text'] ?? '');
                    if ($text !== '') {
                        $textParts[] = $text;
                    }

                    $annotations = $block['annotations'] ?? [];
                    if (! is_array($annotations)) {
                        continue;
                    }

                    foreach ($annotations as $annotation) {
                        if (! is_array($annotation) || ($annotation['type'] ?? null) !== 'url_citation') {
                            continue;
                        }

                        $url = trim((string) ($annotation['url'] ?? ''));
                        $title = trim((string) ($annotation['title'] ?? ''));

                        if ($url !== '') {
                            $citations[] = [
                                'title' => $title !== '' ? $title : $url,
                                'url' => $url,
                            ];
                        }
                    }
                }
            }
        }

        return [
            'text' => trim(implode("\n", $textParts)),
            'citations' => $citations,
        ];
    }

    /**
     * Extract the last base64 image block from Gemini Interactions API `steps`.
     *
     * @param  array<string, mixed>  $payload
     */
    private function extractGeminiImageBase64(array $payload): ?string
    {
        $lastImage = null;
        $steps = $payload['steps'] ?? [];

        if (! is_array($steps)) {
            return null;
        }

        foreach ($steps as $step) {
            if (! is_array($step) || ($step['type'] ?? null) !== 'model_output') {
                continue;
            }

            $contentBlocks = $step['content'] ?? [];
            if (! is_array($contentBlocks)) {
                continue;
            }

            foreach ($contentBlocks as $block) {
                if (! is_array($block) || ($block['type'] ?? null) !== 'image') {
                    continue;
                }

                $data = trim((string) ($block['data'] ?? ''));
                if ($data !== '') {
                    $lastImage = $data;
                }
            }
        }

        return $lastImage;
    }

    /**
     * Format Google Trends related news items as concise prompt context.
     *
     * @param  list<array{title: string, url: string, source: string}>  $newsItems
     */
    private function formatNewsContext(array $newsItems): string
    {
        $lines = [];

        foreach ($newsItems as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            $source = trim((string) ($item['source'] ?? ''));
            $url = trim((string) ($item['url'] ?? ''));

            if ($title === '' && $url === '') {
                continue;
            }

            $lines[] = "- {$title}".($source !== '' ? " ({$source})" : '').($url !== '' ? " — {$url}" : '');
        }

        return implode("\n", $lines);
    }

    /**
     * Parse JSON returned by Gemini, tolerating fenced ```json code blocks or surrounding prose.
     *
     * @return array<string, mixed>
     */
    private function decodeArticleJson(string $rawText): array
    {
        $trimmed = trim($rawText);

        if ($trimmed === '') {
            throw new InvalidArgumentException('Respons teks Gemini kosong.');
        }

        $candidate = $trimmed;

        if (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/i', $trimmed, $matches) === 1) {
            $candidate = trim($matches[1]);
        } elseif (str_contains($trimmed, '{') && str_contains($trimmed, '}')) {
            $start = strpos($trimmed, '{');
            $end = strrpos($trimmed, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $candidate = substr($trimmed, $start, $end - $start + 1);
            }
        }

        $decoded = json_decode($candidate, true);

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Format JSON artikel dari Gemini tidak dapat dibaca.');
        }

        return $decoded;
    }

    /**
     * Deduplicate and validate http(s) reference URLs from grounding citations, JSON output, and RSS items.
     *
     * @param  list<array{title: string, url: string}>  $groundingCitations
     * @param  array<int, mixed>  $jsonSources
     * @param  list<array{title: string, url: string}>  $rssSources
     * @return list<array{title: string, url: string}>
     */
    private function mergeSafeSources(array $groundingCitations, array $jsonSources, array $rssSources): array
    {
        $candidates = array_merge($groundingCitations, $rssSources);

        foreach ($jsonSources as $source) {
            if (! is_array($source)) {
                continue;
            }

            $candidates[] = [
                'title' => trim((string) ($source['title'] ?? '')),
                'url' => trim((string) ($source['url'] ?? '')),
            ];
        }

        $normalized = [];
        $seen = [];

        foreach ($candidates as $item) {
            $url = trim((string) ($item['url'] ?? ''));

            if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
                continue;
            }

            $scheme = Str::lower((string) parse_url($url, PHP_URL_SCHEME));
            if (! in_array($scheme, ['http', 'https'], true)) {
                continue;
            }

            $key = Str::lower($url);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $title = trim((string) ($item['title'] ?? ''));
            $normalized[] = [
                'title' => Str::limit($title !== '' ? $title : (string) parse_url($url, PHP_URL_HOST), 160, ''),
                'url' => $url,
            ];

            if (count($normalized) >= 8) {
                break;
            }
        }

        return $normalized;
    }

    /**
     * Sanitize tags consistently with ArticleServices limits.
     *
     * @param  array<int, mixed>  $rawTags
     * @return list<string>
     */
    private function normalizeTags(array $rawTags): array
    {
        $tags = [];
        $seen = [];

        foreach ($rawTags as $rawTag) {
            if (! is_string($rawTag)) {
                continue;
            }

            $tag = trim((string) preg_replace('/\s+/u', ' ', $rawTag));
            if ($tag === '') {
                continue;
            }

            $tag = mb_substr($tag, 0, ArticleServices::MAX_TAG_LENGTH);
            $key = Str::lower($tag);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $tags[] = $tag;

            if (count($tags) >= ArticleServices::MAX_TAGS) {
                break;
            }
        }

        return $tags;
    }

    /**
     * Embed the generated inline image cleanly and append verified sources when missing.
     *
     * @param  list<array{title: string, url: string}>  $sources
     */
    private function assembleFinalMarkdown(
        string $markdown,
        string $inlineFilename,
        string $inlineAlt,
        ?string $inlineCaption,
        array $sources,
    ): string {
        $clean = (string) preg_replace('/<script\b[^>]*>[\s\S]*?<\/script>/i', '', $markdown);
        $clean = (string) preg_replace('/<!--[\s\S]*?-->/', '', $clean);
        $clean = (string) preg_replace('/!\[[^\]]*\]\(\s*(?:blob:|data:)[^)]*\)/i', '', $clean);
        // Demote any stray Markdown H1 (# ) to H2 (## ) so the page keeps exactly one semantic H1 title.
        $clean = (string) preg_replace('/^#[ \t]+(?=\S)/m', '## ', $clean);
        $clean = trim($clean);

        $safeAlt = trim((string) preg_replace('/[\r\n\[\]]+/', ' ', $inlineAlt));
        $inlineUrl = route('admin.articles.media.show', ['filename' => $inlineFilename], false);
        $imageBlock = "![{$safeAlt}]({$inlineUrl})";

        if ($inlineCaption !== null && $inlineCaption !== '') {
            $safeCaption = trim((string) preg_replace('/[\r\n\*]+/', ' ', $inlineCaption));
            if ($safeCaption !== '') {
                $imageBlock .= "\n\n*{$safeCaption}*";
            }
        }

        if (str_contains($clean, self::INLINE_IMAGE_PLACEHOLDER)) {
            $clean = str_replace(self::INLINE_IMAGE_PLACEHOLDER, "\n\n{$imageBlock}\n\n", $clean);
        } else {
            $paragraphs = preg_split("/\r?\n\r?\n/", $clean) ?: [];
            if (count($paragraphs) >= 2) {
                array_splice($paragraphs, 2, 0, [$imageBlock]);
                $clean = implode("\n\n", $paragraphs);
            } else {
                $clean .= "\n\n{$imageBlock}";
            }
        }

        if ($sources !== [] && ! preg_match('/^#{1,3}\s*Sumber\s+Referensi\b/im', $clean)) {
            $lines = ['## Sumber Referensi', ''];
            foreach ($sources as $source) {
                $safeTitle = trim((string) preg_replace('/[\r\n\[\]]+/', ' ', $source['title']));
                $lines[] = "- [{$safeTitle}]({$source['url']})";
            }
            $clean .= "\n\n".implode("\n", $lines);
        }

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $clean));
    }

    /**
     * Resolve the default author for scheduled AI articles.
     */
    private function resolveAuthor(?User $explicitAuthor): ?User
    {
        if ($explicitAuthor !== null) {
            return $explicitAuthor;
        }

        $configuredId = config('services.google_trends.author_id');
        if (is_numeric($configuredId) && (int) $configuredId > 0) {
            $configuredUser = User::query()->find((int) $configuredId);
            if ($configuredUser !== null) {
                return $configuredUser;
            }
        }

        return User::query()
            ->role([UserRole::SuperAdmin->value, UserRole::Admin->value], 'web')
            ->orderBy('id')
            ->first();
    }

    /**
     * Resolve Gemini's suggested category from the categories table, creating a new active one if missing.
     */
    private function resolveOrCreateCategory(?string $suggestedName): Category
    {
        $cleanName = trim((string) preg_replace('/\s+/u', ' ', (string) $suggestedName));
        $cleanName = Str::limit($cleanName, 100, '');

        if ($cleanName !== '' && $cleanName === Str::lower($cleanName)) {
            $cleanName = Str::title($cleanName);
        }

        $slug = Str::limit(Str::slug($cleanName), 120, '');

        if ($cleanName === '' || $slug === '') {
            $fallback = Category::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->first();

            if ($fallback !== null) {
                return $fallback;
            }

            $cleanName = 'Umum';
            $slug = 'umum';
        }

        $existing = Category::query()
            ->where('slug', $slug)
            ->orWhereRaw('LOWER(name) = ?', [Str::lower($cleanName)])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return Category::query()->firstOrCreate(
            ['slug' => $slug],
            [
                'name' => $cleanName,
                'description' => 'Kategori artikel yang dibuat otomatis oleh AI.',
                'is_active' => true,
            ],
        );
    }

    /**
     * Anchor and harden an image prompt so generated visuals stay strictly relevant and watermark-free.
     */
    private function enrichImagePrompt(string $rawPrompt, string $articleTitle, string $contextSnippet, string $styleLabel): string
    {
        $cleanContext = trim((string) preg_replace('/\s+/u', ' ', strip_tags($contextSnippet)));
        $cleanContext = $this->truncateAtWord($cleanContext, 220);

        if ($rawPrompt === '') {
            $prompt = "{$styleLabel} directly depicting \"{$articleTitle}\".";
            if ($cleanContext !== '') {
                $prompt .= " Visual context: {$cleanContext}.";
            }
        } else {
            $prompt = trim($rawPrompt, " .\t\n\r");
            $prompt .= ". Directly relevant to: \"{$articleTitle}\".";
        }

        if (stripos($prompt, 'no text') === false && stripos($prompt, 'no watermark') === false) {
            $prompt .= ' Clean editorial quality, natural lighting, sharp focus, no text, no letters, no logos, no watermark.';
        }

        return Str::limit($prompt, 1500, '');
    }

    /**
     * Extract short surrounding text near the inline image placeholder as fallback visual context.
     */
    private function extractContextAroundPlaceholder(string $markdown): string
    {
        $pos = strpos($markdown, self::INLINE_IMAGE_PLACEHOLDER);

        if ($pos === false) {
            return '';
        }

        $slice = substr($markdown, max(0, $pos - 240), 480);

        return str_replace(self::INLINE_IMAGE_PLACEHOLDER, ' ', $slice);
    }

    /**
     * Ensure AI-generated editorial image captions carry a transparent "Ilustrasi AI:" label.
     */
    private function normalizeIllustrationCaption(string $caption, string $fallbackSubject): string
    {
        $cleaned = trim((string) preg_replace('/\s+/u', ' ', $caption));

        if ($cleaned === '') {
            return $this->truncateAtWord("Ilustrasi AI: {$fallbackSubject}", 240);
        }

        if (preg_match('/\bilustrasi\s+ai\b/i', $cleaned) !== 1) {
            $cleaned = "Ilustrasi AI: {$cleaned}";
        }

        return $this->truncateAtWord($cleaned, 240);
    }

    /**
     * Truncate text cleanly at a word boundary for SEO metadata and captions.
     */
    private function truncateAtWord(string $value, int $maxLength): string
    {
        $trimmed = trim((string) preg_replace('/\s+/u', ' ', $value));

        if (mb_strlen($trimmed) <= $maxLength) {
            return $trimmed;
        }

        $slice = mb_substr($trimmed, 0, $maxLength);
        $lastSpace = mb_strrpos($slice, ' ');

        if ($lastSpace !== false && $lastSpace > (int) ($maxLength * 0.6)) {
            $slice = mb_substr($slice, 0, $lastSpace);
        }

        return rtrim($slice, ' ,.;:-');
    }

    /**
     * Generate a slug guaranteed unique across active and soft-deleted articles.
     */
    private function generateUniqueSlug(string $title): string
    {
        $base = trim(Str::limit(Str::slug($title), 80, ''), '-');

        if ($base === '') {
            $base = 'artikel-tren-'.now()->format('Ymd');
        }

        $candidate = $base;
        $attempt = 1;

        while (Article::withTrashed()->where('slug', $candidate)->exists()) {
            $attempt++;
            $suffix = '-'.Str::lower(Str::random(4)).'-'.$attempt;
            $candidate = Str::limit($base, 220 - strlen($suffix), '').$suffix;
        }

        return $candidate;
    }

    /**
     * Delete newly stored cover/inline images if processing or DB persistence fails.
     */
    private function cleanupNewFiles(?string $coverPath, ?string $inlineFilename): void
    {
        if ($coverPath !== null && Storage::disk(Article::STORAGE_DISK)->exists($coverPath)) {
            Storage::disk(Article::STORAGE_DISK)->delete($coverPath);
        }

        if ($inlineFilename !== null) {
            $this->articleService->deleteInlineImages([$inlineFilename]);
        }
    }
}
