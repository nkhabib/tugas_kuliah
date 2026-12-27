<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\UserPermission;
use App\Livewire\Admin\ActivityLogs;
use App\Livewire\Admin\Articles\Create as ArticleCreate;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use App\Services\Article\ArticleContract;
use App\Services\Article\ArticleServices;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use ReflectionMethod;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ArticleCreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_unauthorized_users_cannot_access_article_create_page(): void
    {
        $this->get(route('admin.articles.create'))
            ->assertRedirect(route('admin.login'));

        $this->seed(RolePermissionSeeder::class);

        $noRoleUser = User::factory()->create();
        $this->actingAs($noRoleUser)
            ->get(route('admin.articles.create'))
            ->assertForbidden();

        $viewOnlyUser = User::factory()->create();
        $viewOnlyUser->givePermissionTo(UserPermission::ViewArticles->value);
        $this->actingAs($viewOnlyUser)
            ->get(route('admin.articles.create'))
            ->assertForbidden();

        $this->actingAs($viewOnlyUser);
        Livewire::test(ArticleCreate::class)
            ->assertForbidden();
    }

    public function test_authorized_users_can_view_create_page_without_laravel_branding(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Category::factory()->create(['name' => 'Teknologi', 'is_active' => true]);

        $creator = User::factory()->creator()->create();
        $response = $this->actingAs($creator)
            ->get(route('admin.articles.create'))
            ->assertOk()
            ->assertSee('Tulis Artikel Baru')
            ->assertSee('Simpan sebagai Draft')
            ->assertSee('Kategori Artikel')
            ->assertSee('Kesiapan Artikel')
            ->assertSee('Tulis Artikel');

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('admin.articles.create'))
            ->assertOk()
            ->assertSee('Teknologi');
    }

    public function test_user_can_create_draft_article_with_multiple_categories_tags_seo_and_cover_image(): void
    {
        Storage::fake(Article::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $author = User::factory()->creator()->create();
        $tech = Category::factory()->create(['name' => 'Teknologi', 'slug' => 'teknologi', 'is_active' => true]);
        $edu = Category::factory()->create(['name' => 'Pendidikan', 'slug' => 'pendidikan', 'is_active' => true]);
        Category::factory()->inactive()->create(['name' => 'Arsip Lama', 'slug' => 'arsip-lama']);

        $body = implode(' ', array_fill(0, 220, 'artikel'));
        $image = UploadedFile::fake()->image('cover.png', 1200, 675);

        $this->actingAs($author);

        Livewire::test(ArticleCreate::class)
            ->assertSee('Teknologi')
            ->assertSee('Pendidikan')
            ->assertDontSee('Arsip Lama')
            ->set('title', 'Inovasi AI di Kampus 2026')
            ->assertSet('slug', 'inovasi-ai-di-kampus-2026')
            ->set('excerpt', 'Ringkasan singkat mengenai inovasi AI.')
            ->set('content', $body)
            ->set('selectedCategoryIds', [(string) $tech->id, (string) $edu->id])
            ->set('featuredImage', $image)
            ->set('featuredImageAlt', 'Ilustrasi inovasi kampus')
            ->set('featuredImageCaption', 'Dokumentasi Redaksi')
            ->set('tagInput', 'AI, Kampus, ai')
            ->call('addTag')
            ->assertSet('tags', ['AI', 'Kampus'])
            // Pending tag input right before save should be folded in automatically.
            ->set('tagInput', 'Riset')
            ->set('isFeatured', true)
            ->set('allowComments', false)
            ->set('metaTitle', 'SEO Inovasi AI Kampus')
            ->set('metaDescription', 'Deskripsi SEO artikel inovasi AI.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('title', '')
            ->assertSet('slug', '')
            ->assertSet('selectedCategoryIds', [])
            ->assertSet('allowComments', true)
            ->assertDispatched('swal-notify')
            ->assertSee('Draft tersimpan: Inovasi AI di Kampus 2026');

        $article = Article::query()->where('slug', 'inovasi-ai-di-kampus-2026')->first();
        $this->assertNotNull($article);
        $this->assertSame($author->id, $article->author_id);
        $this->assertSame(ArticleStatus::Draft, $article->status);
        $this->assertNull($article->published_at);
        $this->assertTrue($article->is_featured);
        $this->assertFalse($article->allow_comments);
        $this->assertSame(2, $article->reading_time_minutes);
        $this->assertSame(['AI', 'Kampus', 'Riset'], $article->tags);
        $this->assertSame('Ilustrasi inovasi kampus', $article->featured_image_alt);
        $this->assertSame('Dokumentasi Redaksi', $article->featured_image_caption);
        $this->assertSame('SEO Inovasi AI Kampus', $article->meta_title);
        $this->assertSame('Deskripsi SEO artikel inovasi AI.', $article->meta_description);
        $this->assertNotNull($article->featured_image_path);
        Storage::disk(Article::STORAGE_DISK)->assertExists($article->featured_image_path);

        $this->assertEqualsCanonicalizing(
            [$tech->id, $edu->id],
            $article->categories->pluck('id')->all(),
        );

        // Verify English Spatie activity logs were recorded
        $createdLog = Activity::query()
            ->where('log_name', 'articles')
            ->where('event', 'created')
            ->where('subject_id', $article->id)
            ->first();
        $this->assertNotNull($createdLog);
        $this->assertStringContainsString("Created article 'Inovasi AI di Kampus 2026'.", $createdLog->description);

        $categoriesLog = Activity::query()
            ->where('log_name', 'articles')
            ->where('event', 'categories_assigned')
            ->where('subject_id', $article->id)
            ->first();
        $this->assertNotNull($categoriesLog);
        $this->assertStringContainsString('Assigned categories to article', $categoriesLog->description);
        $this->assertEqualsCanonicalizing(
            ['Pendidikan', 'Teknologi'],
            $categoriesLog->properties['categories'],
        );

        // Verify ActivityLogs UI label formatting for Article
        $logsComponent = new ActivityLogs;
        $this->assertSame('Artikel', $logsComponent->logNameLabel('articles'));
        $this->assertSame('Pilih Kategori', $logsComponent->eventLabel('categories_assigned'));
        $this->assertSame('Artikel: Inovasi AI di Kampus 2026', $logsComponent->subjectLabel($createdLog));
    }

    public function test_manual_slug_override_and_auto_reset_work_correctly(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $author = User::factory()->creator()->create();
        $category = Category::factory()->create(['is_active' => true]);

        $this->actingAs($author);

        Livewire::test(ArticleCreate::class)
            ->set('title', 'Judul Awal Artikel')
            ->assertSet('slug', 'judul-awal-artikel')
            ->set('slug', 'Slug Kustom 99')
            ->assertSet('slug', 'slug-kustom-99')
            ->assertSet('slugManuallyEdited', true)
            ->set('title', 'Judul Berubah Lagi')
            ->assertSet('slug', 'slug-kustom-99')
            ->call('resetAutoSlug')
            ->assertSet('slugManuallyEdited', false)
            ->assertSet('slug', 'judul-berubah-lagi')
            ->set('content', 'Konten artikel contoh yang cukup panjang untuk validasi.')
            ->set('selectedCategoryIds', [(string) $category->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('articles', [
            'title' => 'Judul Berubah Lagi',
            'slug' => 'judul-berubah-lagi',
        ]);
    }

    public function test_article_uses_soft_deletes_and_blocks_duplicate_slugs_including_trashed(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $author = User::factory()->admin()->create();
        $category = Category::factory()->create(['is_active' => true]);
        $service = app(ArticleContract::class);

        $article = $service->create($author, [
            'title' => 'Berita Utama Hari Ini',
            'content' => 'Isi berita lengkap untuk pengujian soft delete artikel.',
            'category_ids' => [$category->id],
        ]);

        $this->assertTrue($article->delete());
        $this->assertTrue($article->fresh()->trashed());
        $this->assertSoftDeleted('articles', ['id' => $article->id]);
        $this->assertFalse($service->isSlugAvailable('berita-utama-hari-ini'));

        // Livewire validation rejects slug collision
        $this->actingAs($author);
        Livewire::test(ArticleCreate::class)
            ->set('title', 'Berita Utama Hari Ini')
            ->set('content', 'Isi berita baru yang mencoba memakai slug sama.')
            ->set('selectedCategoryIds', [(string) $category->id])
            ->call('save')
            ->assertHasErrors(['slug']);

        // Service defense-in-depth also throws a descriptive InvalidArgumentException
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tempat sampah');

        $service->create($author, [
            'title' => 'Berita Utama Hari Ini',
            'content' => 'Isi berita baru.',
            'category_ids' => [$category->id],
        ]);
    }

    public function test_validation_and_service_reject_missing_or_inactive_categories_and_invalid_image(): void
    {
        Storage::fake(Article::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $author = User::factory()->creator()->create();
        $inactiveCategory = Category::factory()->inactive()->create(['name' => 'Nonaktif']);

        $this->actingAs($author);

        Livewire::test(ArticleCreate::class)
            ->set('title', '')
            ->set('content', '')
            ->set('selectedCategoryIds', [])
            ->call('save')
            ->assertHasErrors(['title', 'content', 'selectedCategoryIds']);

        Livewire::test(ArticleCreate::class)
            ->set('title', 'Artikel Uji Kategori Nonaktif')
            ->set('content', 'Isi artikel uji yang cukup panjang.')
            ->set('selectedCategoryIds', [(string) $inactiveCategory->id])
            ->set('featuredImage', UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'))
            ->call('save')
            ->assertHasErrors(['selectedCategoryIds.0', 'featuredImage']);

        // Service rejects inactive categories directly as defense in depth
        $service = app(ArticleContract::class);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('nonaktif');

        $service->create($author, [
            'title' => 'Artikel Uji Langsung',
            'content' => 'Isi artikel uji langsung.',
            'category_ids' => [$inactiveCategory->id],
        ]);
    }

    public function test_markdown_preview_sanitizes_html_and_unsafe_links(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $author = User::factory()->creator()->create();

        $this->actingAs($author);

        $component = Livewire::test(ArticleCreate::class)
            ->set('content', "## Judul Aman\n\n<script>alert('xss')</script>\n\n[Klik](javascript:alert(1))\n\n![SvgXss](data:image/svg+xml;base64,PHN2Zz4=)\n\n![Proto](//evil.example/x.png)\n\n![Valid](/khabib/article-media/inline-11111111-1111-4111-8111-111111111111.png)")
            ->call('switchEditorTab', 'preview')
            ->assertSet('editorTab', 'preview')
            ->assertSee('<h2>Judul Aman</h2>', false)
            ->assertDontSee('<script>', false)
            ->assertDontSee('href="javascript:', false);

        $previewHtml = $component->instance()->previewHtml();
        $this->assertStringContainsString('<h2>Judul Aman</h2>', $previewHtml);
        $this->assertStringNotContainsStringIgnoringCase('<script', $previewHtml);
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $previewHtml);
        $this->assertStringNotContainsStringIgnoringCase('data:image', $previewHtml);
        $this->assertStringNotContainsStringIgnoringCase('//evil.example', $previewHtml);
        $this->assertStringContainsString('src="/khabib/article-media/inline-11111111-1111-4111-8111-111111111111.png"', $previewHtml);
        $this->assertStringContainsString('loading="lazy"', $previewHtml);
        $this->assertStringContainsString('referrerpolicy="no-referrer"', $previewHtml);
    }

    public function test_markdown_alignment_directives_render_safely_and_ignore_invalid_directives(): void
    {
        $content = implode("\n\n", [
            'Paragraf normal.',
            ":::align-justify\nTeks rata kanan kiri.\n:::",
            ":::align-center\n## Judul Tengah\n:::",
            ":::align-right\nTeks kanan <script>alert(1)</script>\n:::",
            ":::align-evil\nTidak boleh jadi class bebas.\n:::",
        ]);

        $html = Article::renderSafeMarkdown($content);

        $this->assertStringContainsString('<p>Paragraf normal.</p>', $html);
        $this->assertStringContainsString('<div class="text-justify"><p>Teks rata kanan kiri.</p></div>', $html);
        $this->assertStringContainsString('<div class="text-center"><h2>Judul Tengah</h2></div>', $html);
        $this->assertStringContainsString('<div class="text-right"><p>Teks kanan alert(1)</p></div>', $html);
        $this->assertStringNotContainsStringIgnoringCase('<script', $html);
        $this->assertStringNotContainsString('text-evil', $html);

        // Alignment directive markers must not inflate article word count
        $this->assertSame(4, Article::countWords(":::align-justify\nSatu dua tiga empat\n:::"));
    }

    public function test_inline_image_is_stored_on_filesystem_streamed_securely_and_cleaned_up_when_unused(): void
    {
        Storage::fake(Article::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $author = User::factory()->creator()->create();
        $category = Category::factory()->create(['is_active' => true]);
        $image = UploadedFile::fake()->image('diagram.png', 800, 500);

        // Guest and view-only users cannot upload inline images via CKEditor endpoint
        $this->postJson(route('admin.articles.media.store'), ['upload' => $image])
            ->assertUnauthorized();

        $viewOnly = User::factory()->create();
        $viewOnly->givePermissionTo(UserPermission::ViewArticles->value);
        $this->actingAs($viewOnly)
            ->postJson(route('admin.articles.media.store'), ['upload' => $image])
            ->assertForbidden();

        // Authorized creator uploads via CKEditor POST endpoint
        $this->actingAs($author);

        $uploadResponse = $this->postJson(route('admin.articles.media.store'), [
            'upload' => $image,
        ])->assertCreated()
            ->assertJsonStructure(['url', 'filename']);

        $filename = (string) $uploadResponse->json('filename');
        $mediaUrl = (string) $uploadResponse->json('url');

        $this->assertMatchesRegularExpression(Article::INLINE_FILENAME_PATTERN, $filename);
        Storage::disk(Article::STORAGE_DISK)->assertExists(Article::INLINE_IMAGE_DIRECTORY.'/'.$filename);

        // Authorized streaming returns image with strict security headers
        $response = $this->get($mediaUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));

        // Guest and user without article permissions cannot fetch draft inline images
        auth()->logout();
        $this->get($mediaUrl)->assertRedirect(route('admin.login'));

        $noPermUser = User::factory()->create();
        $this->actingAs($noPermUser)->get($mediaUrl)->assertForbidden();

        // Register uploaded inline images in Livewire -> referenced kept, unused deleted on save
        $this->actingAs($author);
        $unusedUpload = $this->postJson(route('admin.articles.media.store'), [
            'upload' => UploadedFile::fake()->image('unused.webp', 400, 300),
        ])->assertCreated();
        $unusedFilename = (string) $unusedUpload->json('filename');

        Livewire::test(ArticleCreate::class)
            ->assertSet('editorTab', 'visual')
            ->call('registerUploadedInlineImage', $filename)
            ->call('registerUploadedInlineImage', $unusedFilename)
            ->set('title', 'Artikel Dengan Gambar Inline')
            ->set('content', "Paragraf pembuka.\n\n![Diagram Aman 2026]({$mediaUrl})\n\nParagraf penutup.")
            ->set('selectedCategoryIds', [(string) $category->id])
            ->call('save')
            ->assertHasNoErrors();

        $saved = Article::query()->where('slug', 'artikel-dengan-gambar-inline')->firstOrFail();
        $this->assertStringContainsString($mediaUrl, $saved->content);
        $this->assertStringNotContainsString('data:image', $saved->content);
        Storage::disk(Article::STORAGE_DISK)->assertExists(Article::INLINE_IMAGE_DIRECTORY.'/'.$filename);
        Storage::disk(Article::STORAGE_DISK)->assertMissing(Article::INLINE_IMAGE_DIRECTORY.'/'.$unusedFilename);
    }

    public function test_inline_image_rejects_svg_and_non_image_files_and_cleans_up_on_reset(): void
    {
        Storage::fake(Article::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $author = User::factory()->creator()->create();
        $this->actingAs($author);

        $svg = UploadedFile::fake()->createWithContent('xss.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->postJson(route('admin.articles.media.store'), ['upload' => $svg])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['upload']);

        // Service rejects SVG directly as defense in depth
        $service = app(ArticleContract::class);
        try {
            $service->storeInlineImage($svg);
            $this->fail('Expected SVG upload to be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Format gambar tidak didukung', $exception->getMessage());
        }

        // Valid upload registered on component followed by resetForm deletes the orphan file
        $uploadResponse = $this->postJson(route('admin.articles.media.store'), [
            'upload' => UploadedFile::fake()->image('temp.jpg', 500, 300),
        ])->assertCreated();
        $tempFilename = (string) $uploadResponse->json('filename');
        Storage::disk(Article::STORAGE_DISK)->assertExists(Article::INLINE_IMAGE_DIRECTORY.'/'.$tempFilename);

        Livewire::test(ArticleCreate::class)
            ->call('registerUploadedInlineImage', $tempFilename)
            ->call('resetForm')
            ->assertDispatched('article-reset-editor');

        Storage::disk(Article::STORAGE_DISK)->assertMissing(Article::INLINE_IMAGE_DIRECTORY.'/'.$tempFilename);
    }

    public function test_image_security_blocks_polyglot_php_payload_fake_headers_and_blob_urls(): void
    {
        Storage::fake(Article::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $author = User::factory()->creator()->create();
        $category = Category::factory()->create(['is_active' => true]);
        $this->actingAs($author);

        // 1. Valid PNG bytes appended with an embedded PHP webshell must be rejected
        $cleanPng = UploadedFile::fake()->image('shell.png', 200, 200);
        $polyglotBytes = file_get_contents($cleanPng->getRealPath()).'<?php system($_GET["c"]); ?>';
        $polyglot = UploadedFile::fake()->createWithContent('polyglot.png', $polyglotBytes);

        $this->postJson(route('admin.articles.media.store'), ['upload' => $polyglot])
            ->assertUnprocessable()
            ->assertJsonPath('error.message', 'Berkas gambar ditolak karena mengandung pola skrip atau konten berbahaya.');

        // 1b. Short-echo PHP webshell and SVG XSS appended after PNG EOF must still be rejected
        $shortEchoPolyglot = UploadedFile::fake()->createWithContent(
            'short-echo.png',
            file_get_contents($cleanPng->getRealPath()).'<?=$_GET["c"]?>',
        );
        $this->postJson(route('admin.articles.media.store'), ['upload' => $shortEchoPolyglot])
            ->assertUnprocessable()
            ->assertJsonPath('error.message', 'Berkas gambar ditolak karena mengandung pola skrip atau konten berbahaya.');

        $svgPolyglot = UploadedFile::fake()->createWithContent(
            'svg-xss.png',
            file_get_contents($cleanPng->getRealPath()).'<svg onload=alert(1)>',
        );
        $this->postJson(route('admin.articles.media.store'), ['upload' => $svgPolyglot])
            ->assertUnprocessable()
            ->assertJsonPath('error.message', 'Berkas gambar ditolak karena mengandung pola skrip atau konten berbahaya.');

        // 1c. Random 3-byte "<?=" collision inside a PNG IDAT/tEXt payload (non-PHP context) must not false-positive
        $rawCleanPng = (string) file_get_contents($cleanPng->getRealPath());
        $iendPos = strpos($rawCleanPng, "\x00\x00\x00\x00IEND");
        $this->assertNotFalse($iendPos);
        $chunkType = 'tEXt';
        $chunkData = "Comment\x00<?=\x9a\xff\x01";
        $chunk = pack('N', strlen($chunkData)).$chunkType.$chunkData.pack('N', crc32($chunkType.$chunkData));
        $binaryCollisionPng = UploadedFile::fake()->createWithContent(
            'screenshot-collision.png',
            substr($rawCleanPng, 0, $iendPos).$chunk.substr($rawCleanPng, $iendPos),
        );
        $collisionResponse = $this->postJson(route('admin.articles.media.store'), ['upload' => $binaryCollisionPng])
            ->assertCreated();
        $collisionSaved = Storage::disk(Article::STORAGE_DISK)->get(
            Article::INLINE_IMAGE_DIRECTORY.'/'.$collisionResponse->json('filename'),
        );
        $this->assertStringNotContainsString('<?=', $collisionSaved);

        // 1d. Screenshot whose compressed IDAT or binary iCCP chunks contain "<?php"/"<?="/"<script>" bytes must NOT false-positive
        $fakeLiteralIdat = 'pixel<?php system(1);?><?=a<script>';
        $literalIdatChunk = pack('N', strlen($fakeLiteralIdat)).'IDAT'.$fakeLiteralIdat.pack('N', crc32('IDAT'.$fakeLiteralIdat));
        $fakeIccpData = "ICC\x00\x00".'<?php echo 1; ?><?=a<script>';
        $fakeIccpChunk = pack('N', strlen($fakeIccpData)).'iCCP'.$fakeIccpData.pack('N', crc32('iCCP'.$fakeIccpData));

        $serviceForScan = new ArticleServices;
        $method = new ReflectionMethod($serviceForScan, 'rejectMaliciousImagePayload');
        $rawCollisionInsideIdatAndIccp = substr($rawCleanPng, 0, $iendPos).$fakeIccpChunk.$literalIdatChunk.substr($rawCleanPng, $iendPos);
        $method->invoke($serviceForScan, $rawCollisionInsideIdatAndIccp, 'image/png');

        // Build a valid GD PNG and verify PHP payload inside a tEXt metadata chunk IS rejected
        $evilMetaData = "Comment\x00<?php system(\$_GET['c']); ?>";
        $evilMetaChunk = pack('N', strlen($evilMetaData)).'tEXt'.$evilMetaData.pack('N', crc32('tEXt'.$evilMetaData));
        $evilMetaPng = UploadedFile::fake()->createWithContent(
            'evil-meta.png',
            substr($rawCleanPng, 0, $iendPos).$evilMetaChunk.substr($rawCleanPng, $iendPos),
        );
        $this->postJson(route('admin.articles.media.store'), ['upload' => $evilMetaPng])
            ->assertUnprocessable()
            ->assertJsonPath('error.message', 'Berkas gambar ditolak karena mengandung pola skrip atau konten berbahaya.');

        // 1e. JPEG with <script> inside COM metadata segment must be rejected
        $cleanJpg = UploadedFile::fake()->image('photo.jpg', 120, 90);
        $rawJpg = (string) file_get_contents($cleanJpg->getRealPath());
        $comPayload = '<script>alert(1)</script>';
        $comSegment = "\xFF\xFE".pack('n', strlen($comPayload) + 2).$comPayload;
        $evilJpg = UploadedFile::fake()->createWithContent(
            'evil-comment.jpg',
            substr($rawJpg, 0, 2).$comSegment.substr($rawJpg, 2),
        );
        $this->postJson(route('admin.articles.media.store'), ['upload' => $evilJpg])
            ->assertUnprocessable()
            ->assertJsonPath('error.message', 'Berkas gambar ditolak karena mengandung pola skrip atau konten berbahaya.');

        // 2. Fake text file disguised as .png must be rejected
        $fakePng = UploadedFile::fake()->createWithContent('fake.png', 'not actually an image');
        $this->postJson(route('admin.articles.media.store'), ['upload' => $fakePng])
            ->assertUnprocessable();

        // 3. Valid clean PNG is re-encoded by GD (trailing benign comment stripped cleanly)
        $withTrailing = UploadedFile::fake()->image('clean.png', 160, 120);
        $withNoiseBytes = file_get_contents($withTrailing->getRealPath()).'BENIGN_TRAILING_NOISE_MARKER';
        $withNoise = UploadedFile::fake()->createWithContent('clean.png', $withNoiseBytes);

        $cleanResponse = $this->postJson(route('admin.articles.media.store'), ['upload' => $withNoise])
            ->assertCreated();
        $savedPath = Article::INLINE_IMAGE_DIRECTORY.'/'.$cleanResponse->json('filename');
        $storedBytes = Storage::disk(Article::STORAGE_DISK)->get($savedPath);
        $this->assertStringNotContainsString('BENIGN_TRAILING_NOISE_MARKER', $storedBytes);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $storedBytes);

        // 4. Service defense in depth rejects leftover blob: URLs in saved Markdown
        $service = app(ArticleContract::class);
        try {
            $service->create($author, [
                'title' => 'Artikel Blob Ditolak',
                'content' => 'Konten ![Temp](blob:http://localhost/1234-5678)',
                'category_ids' => [$category->id],
            ]);
            $this->fail('Expected blob: image URL to be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('gambar sementara', $exception->getMessage());
        }
    }

    public function test_remove_inline_image_deletes_owned_file_immediately_and_ignores_foreign_files(): void
    {
        Storage::fake(Article::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $author = User::factory()->creator()->create();
        $service = app(ArticleContract::class);
        $foreign = $service->storeInlineImage(UploadedFile::fake()->image('foreign.png', 300, 200));
        $owned = $service->storeInlineImage(UploadedFile::fake()->image('owned.png', 300, 200));

        $this->actingAs($author);

        Livewire::test(ArticleCreate::class)
            ->call('registerUploadedInlineImage', $owned['filename'])
            ->set('content', "Sebelum\n\n![Foto Uji]({$owned['url']})\n\nSesudah")
            // Foreign filename must never be deleted
            ->call('removeInlineImage', $foreign['filename'])
            // Owned filename is deleted immediately and stripped from content
            ->call('removeInlineImage', $owned['filename'])
            ->assertSet('uploadedInlineImages', [])
            ->assertSet('content', "Sebelum\n\nSesudah")
            ->assertDispatched('swal-notify');

        Storage::disk(Article::STORAGE_DISK)->assertMissing(Article::INLINE_IMAGE_DIRECTORY.'/'.$owned['filename']);
        Storage::disk(Article::STORAGE_DISK)->assertExists(Article::INLINE_IMAGE_DIRECTORY.'/'.$foreign['filename']);

        // Silent auto-cleanup call from CKEditor removes the file without popping a disruptive alert
        $silent = $service->storeInlineImage(UploadedFile::fake()->image('silent.png', 300, 200));
        Livewire::test(ArticleCreate::class)
            ->call('registerUploadedInlineImage', $silent['filename'])
            ->call('removeInlineImage', $silent['filename'], false)
            ->assertSet('uploadedInlineImages', [])
            ->assertNotDispatched('swal-notify');

        Storage::disk(Article::STORAGE_DISK)->assertMissing(Article::INLINE_IMAGE_DIRECTORY.'/'.$silent['filename']);
    }

    public function test_save_draft_button_renders_inline_without_button_spinner_and_includes_global_loader(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $author = User::factory()->creator()->create();

        $response = $this->actingAs($author)
            ->get(route('admin.articles.create'))
            ->assertOk()
            ->assertSee('id="global-loading-overlay"', false)
            ->assertDontSee('wire:loading.remove wire:target="save"', false)
            ->assertDontSee('Memproses...</button>', false);

        $this->assertMatchesRegularExpression(
            '/<button[^>]*inline-flex[^>]*items-center[^>]*justify-center[^>]*gap-2[^>]*whitespace-nowrap[^>]*wire:target="save"/s',
            $response->getContent(),
        );
    }

    public function test_tag_limit_category_selection_helpers_and_form_reset(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $author = User::factory()->creator()->create();
        $catA = Category::factory()->create(['name' => 'Ekonomi', 'slug' => 'ekonomi', 'is_active' => true]);
        $catB = Category::factory()->create(['name' => 'Olahraga', 'slug' => 'olahraga', 'is_active' => true]);

        $this->actingAs($author);

        $component = Livewire::test(ArticleCreate::class)
            ->set('categorySearch', 'eko')
            ->assertSee('Ekonomi')
            ->assertDontSee('Olahraga')
            ->call('selectAllVisibleCategories')
            ->assertSet('selectedCategoryIds', [(string) $catA->id])
            ->set('categorySearch', '')
            ->call('selectAllVisibleCategories')
            ->assertSet('selectedCategoryIds', [(string) $catA->id, (string) $catB->id])
            ->call('clearSelectedCategories')
            ->assertSet('selectedCategoryIds', [])
            ->set('tagInput', 't1, t2, t3, t4, t5, t6, t7, t8, t9, t10, t11')
            ->call('addTag')
            ->assertHasErrors(['tagInput']);

        $this->assertCount(10, $component->get('tags'));

        $component
            ->call('removeTag', 0)
            ->assertCount('tags', 9)
            ->set('title', 'Draft Sementara')
            ->call('resetForm')
            ->assertSet('title', '')
            ->assertSet('tags', [])
            ->assertDispatched('swal-notify');
    }

    public function test_persistent_middleware_blocks_save_after_permission_revoked(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->givePermissionTo([UserPermission::ViewArticles->value, UserPermission::CreateArticles->value]);
        $category = Category::factory()->create(['is_active' => true]);

        $this->actingAs($user);

        $component = Livewire::test(ArticleCreate::class)
            ->set('title', 'Artikel Tanpa Izin')
            ->set('content', 'Konten artikel yang tidak boleh tersimpan.')
            ->set('selectedCategoryIds', [(string) $category->id]);

        $user->revokePermissionTo(UserPermission::CreateArticles->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component
            ->call('save')
            ->assertForbidden();

        $this->assertDatabaseMissing('articles', ['title' => 'Artikel Tanpa Izin']);
    }
}
