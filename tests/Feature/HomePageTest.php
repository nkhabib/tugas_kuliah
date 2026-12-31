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

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_shows_topbar_ads_first_ten_active_categories_and_three_column_sections(): void
    {
        $this->seed(AdvertisementSeeder::class);

        $inactive = Category::factory()->inactive()->create(['name' => 'Kategori Nonaktif']);

        $activeCategories = collect();
        for ($i = 1; $i <= 12; $i++) {
            $activeCategories->push(Category::factory()->create([
                'name' => sprintf('Kategori %02d', $i),
                'slug' => sprintf('kategori-%02d', $i),
                'is_active' => true,
            ]));
        }

        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('Cari berita, artikel, atau penulis...', false)
            ->assertSee('Gabung')
            ->assertSee('Ruang Iklan')
            ->assertSee('Banner Iklan Utama')
            ->assertSee('Iklan Kiri')
            ->assertSee('Iklan / Gambar')
            ->assertSee('Artikel Lainnya')
            ->assertSee('Semua')
            ->assertDontSee($inactive->name)
            ->assertDontSee('/khabib', false);

        foreach ($activeCategories->take(10) as $category) {
            $response->assertSee($category->name);
        }

        foreach ($activeCategories->slice(10) as $extraCategory) {
            $response->assertDontSee($extraCategory->name);
        }
    }

    public function test_homepage_displays_featured_headline_without_duplicating_in_main_feed(): void
    {
        $author = User::factory()->create(['name' => 'Penulis Redaksi']);
        $category = Category::factory()->create(['name' => 'Berita', 'slug' => 'berita']);

        $featured = Article::factory()->published()->featured()->for($author, 'author')->create([
            'title' => 'Sorotan Utama Hari Ini',
            'published_at' => now()->subHours(2),
        ]);
        $featured->categories()->attach($category);

        $latest = Article::factory()->published()->for($author, 'author')->create([
            'title' => 'Artikel Terbaru Biasa',
            'published_at' => now()->subHour(),
        ]);
        $latest->categories()->attach($category);

        $draft = Article::factory()->for($author, 'author')->create([
            'title' => 'Artikel Draft Rahasia',
            'status' => ArticleStatus::Draft,
        ]);
        $draft->categories()->attach($category);

        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('Headline')
            ->assertSee('Sorotan Utama Hari Ini')
            ->assertSee('Artikel Terbaru Biasa')
            ->assertSee('Penulis Redaksi')
            ->assertDontSee('Artikel Draft Rahasia');

        $bodyHtml = (string) preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $response->getContent());
        $this->assertSame(1, substr_count($bodyHtml, 'Sorotan Utama Hari Ini'));
    }

    public function test_homepage_filters_articles_by_category_and_search_query(): void
    {
        $author = User::factory()->create();
        $tech = Category::factory()->create(['name' => 'Teknologi', 'slug' => 'teknologi']);
        $mystery = Category::factory()->create(['name' => 'Misteri', 'slug' => 'misteri']);

        $techHeadline = Article::factory()->published()->featured()->for($author, 'author')->create([
            'title' => 'Kemajuan Kecerdasan Buatan',
            'excerpt' => 'Riset terbaru teknologi modern.',
        ]);
        $techHeadline->categories()->attach($tech);

        $techSecond = Article::factory()->published()->for($author, 'author')->create([
            'title' => 'Inovasi Energi Surya Kampus',
            'excerpt' => 'Panel surya generasi baru.',
        ]);
        $techSecond->categories()->attach($tech);

        $mysteryArticle = Article::factory()->published()->for($author, 'author')->create([
            'title' => 'Misteri Pulau Tak Berpenghuni',
            'excerpt' => 'Kisah unik di balik kabut laut.',
        ]);
        $mysteryArticle->categories()->attach($mystery);

        $categoryResponse = $this->get(route('home', ['kategori' => 'teknologi']));
        $categoryResponse->assertOk()
            ->assertSee('Berita Utama · Teknologi')
            ->assertSee('Kemajuan Kecerdasan Buatan')
            ->assertSee('Inovasi Energi Surya Kampus');

        $mainColumnHtml = Str::between(
            $categoryResponse->getContent(),
            'Artikel Teknologi',
            'side-articles-heading',
        );
        $this->assertStringContainsString('Inovasi Energi Surya Kampus', $mainColumnHtml);
        $this->assertStringNotContainsString('Misteri Pulau Tak Berpenghuni', $mainColumnHtml);

        $searchResponse = $this->get(route('home', ['q' => 'Pulau']));
        $searchResponse->assertOk()
            ->assertSee('Hasil Pencarian:')
            ->assertSee('Misteri Pulau Tak Berpenghuni');

        $searchMainColumnHtml = Str::between(
            $searchResponse->getContent(),
            'Hasil Pencarian:',
            'side-articles-heading',
        );
        $this->assertStringContainsString('Misteri Pulau Tak Berpenghuni', $searchMainColumnHtml);
        $this->assertStringNotContainsString('Kemajuan Kecerdasan Buatan', $searchMainColumnHtml);
    }

    public function test_public_cover_route_serves_only_published_articles(): void
    {
        Storage::fake(Article::STORAGE_DISK);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR2kAAAAASUVORK5CYII=');
        $publishedFilename = 'cover-'.Str::uuid().'.png';
        $draftFilename = 'cover-'.Str::uuid().'.png';
        $scheduledFilename = 'cover-'.Str::uuid().'.png';

        Storage::disk(Article::STORAGE_DISK)->put(Article::STORAGE_DIRECTORY.'/'.$publishedFilename, $pngBytes);
        Storage::disk(Article::STORAGE_DISK)->put(Article::STORAGE_DIRECTORY.'/'.$draftFilename, $pngBytes);
        Storage::disk(Article::STORAGE_DISK)->put(Article::STORAGE_DIRECTORY.'/'.$scheduledFilename, $pngBytes);

        $published = Article::factory()->published()->create([
            'featured_image_path' => Article::STORAGE_DIRECTORY.'/'.$publishedFilename,
            'published_at' => now()->subMinute(),
        ]);

        $draft = Article::factory()->create([
            'status' => ArticleStatus::Draft,
            'featured_image_path' => Article::STORAGE_DIRECTORY.'/'.$draftFilename,
        ]);

        $future = Article::factory()->published()->create([
            'featured_image_path' => Article::STORAGE_DIRECTORY.'/'.$scheduledFilename,
            'published_at' => now()->addDay(),
        ]);

        $this->get(route('articles.cover.public', ['article' => $published->id]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; sandbox");

        $this->get(route('articles.cover.public', ['article' => $draft->id]))
            ->assertNotFound();

        $this->get(route('articles.cover.public', ['article' => $future->id]))
            ->assertNotFound();
    }

    public function test_authenticated_user_sees_dashboard_link_instead_of_join_button(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertDontSee('id="open-join-dialog"', false);
    }

    public function test_homepage_outputs_seo_metadata_open_graph_canonical_and_json_ld(): void
    {
        $category = Category::factory()->create([
            'name' => 'Teknologi',
            'slug' => 'teknologi',
            'description' => 'Berita inovasi dan teknologi terkini.',
        ]);

        $article = Article::factory()->published()->featured()->create([
            'title' => 'Panduan SEO Modern Portal Berita',
            'published_at' => now()->subHour(),
        ]);
        $article->categories()->attach($category);

        // Default homepage: indexable + canonical + JSON-LD WebSite/NewsMediaOrganization/ItemList
        $homeResponse = $this->get(route('home'));
        $homeResponse->assertOk()
            ->assertSee('Langsung ke konten utama')
            ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
            ->assertSee('index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1', false)
            ->assertSee('property="og:type" content="website"', false)
            ->assertSee('name="twitter:card"', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('NewsMediaOrganization', false)
            ->assertSee('SearchAction', false)
            ->assertSee('"alternateName":["', false)
            ->assertSee('data-nosnippet', false);

        // Category view: canonical includes kategori + BreadcrumbList schema
        $categoryResponse = $this->get(route('home', ['kategori' => 'teknologi']));
        $categoryResponse->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('home', ['kategori' => 'teknologi']).'">', false)
            ->assertSee('Berita inovasi dan teknologi terkini.')
            ->assertSee('BreadcrumbList', false);

        // Search view: noindex, follow to prevent internal search index bloat
        $searchResponse = $this->get(route('home', ['q' => 'SEO']));
        $searchResponse->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('<link rel="canonical" href="'.route('home').'">', false);
    }
}
