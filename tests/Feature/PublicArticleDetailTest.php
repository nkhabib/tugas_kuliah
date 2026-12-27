<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\AdvertisementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicArticleDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_cards_link_to_public_article_detail_page_and_all_ads_remain_visible(): void
    {
        $this->seed(AdvertisementSeeder::class);

        $author = User::factory()->create(['name' => 'Rina Redaksi']);
        $category = Category::factory()->create(['name' => 'Teknologi', 'slug' => 'teknologi']);

        $headline = Article::factory()->published()->featured()->for($author, 'author')->create([
            'title' => 'Terobosan AI Kampus 2026',
            'slug' => 'terobosan-ai-kampus-2026',
            'excerpt' => 'Ringkasan terobosan penting AI di dunia kampus.',
            'content' => "## Subjudul Utama\n\nParagraf isi artikel yang **informatif**.\n\n<script>alert('xss')</script>\n\n:::align-center\nKutipan rata tengah.\n:::",
            'tags' => ['ai', 'kampus'],
            'published_at' => now()->subHour(),
            'views_count' => 10,
        ]);
        $headline->categories()->attach($category);

        $related = Article::factory()->published()->for($author, 'author')->create([
            'title' => 'Artikel Terkait Teknologi',
            'slug' => 'artikel-terkait-teknologi',
            'published_at' => now()->subMinutes(30),
        ]);
        $related->categories()->attach($category);

        // Homepage contains direct links to the public detail route
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('articles.show', ['slug' => $headline->slug]), false)
            ->assertSee(route('articles.show', ['slug' => $related->slug]), false);

        // Public detail renders full sanitized content, metadata, tags, related articles, AND all ad placements
        $response = $this->get(route('articles.show', ['slug' => $headline->slug]))
            ->assertOk()
            ->assertSee('Terobosan AI Kampus 2026')
            ->assertSee('Ringkasan terobosan penting AI di dunia kampus.')
            ->assertSee('Rina Redaksi')
            ->assertSee('<h2>Subjudul Utama</h2>', false)
            ->assertSee('<strong>informatif</strong>', false)
            ->assertSee('<div class="text-center"><p>Kutipan rata tengah.</p></div>', false)
            ->assertDontSee("<script>alert('xss')</script>", false)
            ->assertDontSee("alert('xss')", false)
            ->assertSee('#ai')
            ->assertSee('#kampus')
            ->assertSee('Baca Juga')
            ->assertSee('Artikel Terkait Teknologi')
            ->assertSee('Ruang Iklan')
            ->assertSee('Banner Iklan Utama')
            ->assertSee('Iklan Kiri')
            ->assertSee('Iklan / Gambar')
            ->assertSee('Artikel Lainnya')
            ->assertSee('property="og:type" content="article"', false)
            ->assertSee('NewsArticle', false)
            ->assertSee('BreadcrumbList', false);

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());

        // View counter increments once per session without updating updated_at
        $originalUpdatedAt = $headline->updated_at?->toIso8601String();
        $this->assertSame(11, $headline->fresh()->views_count);
        $this->assertSame($originalUpdatedAt, $headline->fresh()->updated_at?->toIso8601String());

        // Repeating request in the same session does not inflate views_count
        $this->get(route('articles.show', ['slug' => $headline->slug]))->assertOk();
        $this->assertSame(11, $headline->fresh()->views_count);
    }

    public function test_unpublished_future_or_trashed_articles_return_404_on_public_detail_route(): void
    {
        $draft = Article::factory()->create(['slug' => 'draft-tidak-publik', 'status' => ArticleStatus::Draft]);
        $pending = Article::factory()->create(['slug' => 'pending-tidak-publik', 'status' => ArticleStatus::PendingReview]);
        $future = Article::factory()->published()->create(['slug' => 'terbit-masa-depan', 'published_at' => now()->addDay()]);
        $trashed = Article::factory()->published()->create(['slug' => 'terbit-di-sampah']);
        $trashed->delete();

        $this->get(route('articles.show', ['slug' => $draft->slug]))->assertNotFound();
        $this->get(route('articles.show', ['slug' => $pending->slug]))->assertNotFound();
        $this->get(route('articles.show', ['slug' => $future->slug]))->assertNotFound();
        $this->get(route('articles.show', ['slug' => $trashed->slug]))->assertNotFound();
        $this->get(route('articles.show', ['slug' => 'tidak-ada-sama-sekali']))->assertNotFound();
    }

    public function test_public_inline_media_streams_only_referenced_images_from_published_articles(): void
    {
        Storage::fake(Article::STORAGE_DISK);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR2kAAAAASUVORK5CYII=');
        $usedFile = 'inline-'.Str::uuid().'.png';
        $unreferencedFile = 'inline-'.Str::uuid().'.png';

        Storage::disk(Article::STORAGE_DISK)->put(Article::INLINE_IMAGE_DIRECTORY.'/'.$usedFile, $pngBytes);
        Storage::disk(Article::STORAGE_DISK)->put(Article::INLINE_IMAGE_DIRECTORY.'/'.$unreferencedFile, $pngBytes);

        $published = Article::factory()->published()->create([
            'slug' => 'artikel-dengan-gambar-inline',
            'content' => "Lihat gambar:\n\n![Ilustrasi](/khabib/article-media/{$usedFile})",
            'published_at' => now()->subMinute(),
        ]);

        // Public detail rewrites private admin media URL to the article-scoped public media route
        $expectedPublicMediaUrl = route('articles.media.public', [
            'article' => $published->id,
            'filename' => $usedFile,
        ], false);

        $this->get(route('articles.show', ['slug' => $published->slug]))
            ->assertOk()
            ->assertSee($expectedPublicMediaUrl, false)
            ->assertDontSee('/khabib/article-media/'.$usedFile, false);

        // Referenced inline image streams publicly with strict security headers
        $this->get(route('articles.media.public', ['article' => $published->id, 'filename' => $usedFile]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; sandbox");

        // Unreferenced inline image belonging to another article is blocked (404)
        $this->get(route('articles.media.public', ['article' => $published->id, 'filename' => $unreferencedFile]))
            ->assertNotFound();

        // Draft article inline image is blocked (404)
        $draft = Article::factory()->create([
            'status' => ArticleStatus::Draft,
            'content' => "![Rahasia](/khabib/article-media/{$usedFile})",
        ]);

        $this->get(route('articles.media.public', ['article' => $draft->id, 'filename' => $usedFile]))
            ->assertNotFound();
    }
}
