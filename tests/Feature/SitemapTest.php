<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(SiteSetting::CACHE_KEY);
    }

    public function test_sitemap_route_returns_valid_xml_without_lastmod_when_settings_not_persisted(): void
    {
        config(['app.url' => 'https://portal.example.com']);

        $response = $this->get(route('sitemap'));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=3600', (string) $response->headers->get('Cache-Control'));

        $xml = simplexml_load_string((string) $response->getContent());
        $this->assertNotFalse($xml);
        $this->assertSame('urlset', $xml->getName());
        $this->assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $xml->getNamespaces()[''] ?? null);
        $this->assertCount(3, $xml->url);
        $this->assertSame('https://portal.example.com/', (string) $xml->url[0]->loc);
        $this->assertSame('weekly', (string) $xml->url[0]->changefreq);
        $this->assertSame('1.0', (string) $xml->url[0]->priority);
        $this->assertSame('', (string) $xml->url[0]->lastmod);
        $this->assertSame('https://portal.example.com/kebijakan-privasi', (string) $xml->url[1]->loc);
        $this->assertSame('https://portal.example.com/hapus-data', (string) $xml->url[2]->loc);
        $this->assertStringNotContainsString('/khabib', (string) $response->getContent());
    }

    public function test_sitemap_includes_lastmod_when_site_setting_exists(): void
    {
        config(['app.url' => 'https://portal.example.com/']);

        $setting = SiteSetting::query()->create(SiteSetting::defaults());
        Cache::forget(SiteSetting::CACHE_KEY);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();

        $xml = simplexml_load_string((string) $response->getContent());
        $this->assertNotFalse($xml);
        $this->assertSame('https://portal.example.com/', (string) $xml->url[0]->loc);
        $this->assertSame($setting->updated_at->toAtomString(), (string) $xml->url[0]->lastmod);
    }

    public function test_sitemap_falls_back_to_request_url_when_app_url_is_localhost(): void
    {
        config(['app.url' => 'http://localhost']);

        $response = $this->get('https://live.example.org/sitemap.xml');

        $response->assertOk();

        $xml = simplexml_load_string((string) $response->getContent());
        $this->assertNotFalse($xml);
        $this->assertSame('https://live.example.org/', (string) $xml->url[0]->loc);
    }

    public function test_robots_txt_route_returns_expected_directives_and_sitemap_url(): void
    {
        config(['app.url' => 'https://portal.example.com']);

        $this->assertFileDoesNotExist(public_path('robots.txt'));

        $response = $this->get(route('robots'));

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=3600', (string) $response->headers->get('Cache-Control'));

        $expected = implode("\n", [
            'User-agent: *',
            'Allow: /',
            'Disallow: /khabib',
            'Disallow: /member',
            'Disallow: /oauth',
            'Disallow: /ads/*/click',
            '',
            'Sitemap: https://portal.example.com/sitemap.xml',
            '',
        ]);

        $this->assertSame($expected, $response->getContent());
    }

    public function test_robots_txt_falls_back_to_request_url_when_app_url_is_localhost(): void
    {
        config(['app.url' => 'http://localhost']);

        $response = $this->get('https://live.example.org/robots.txt');

        $response->assertOk()
            ->assertSee('Sitemap: https://live.example.org/sitemap.xml', false);
    }

    public function test_sitemap_includes_only_published_active_articles(): void
    {
        config(['app.url' => 'https://portal.example.com']);

        $published = Article::factory()->published()->create([
            'slug' => 'artikel-publik-sitemap',
            'published_at' => now()->subHour(),
        ]);
        Article::factory()->create([
            'slug' => 'artikel-draft-sitemap',
            'status' => ArticleStatus::Draft,
        ]);
        Article::factory()->published()->create([
            'slug' => 'artikel-masa-depan-sitemap',
            'published_at' => now()->addDay(),
        ]);
        $trashed = Article::factory()->published()->create([
            'slug' => 'artikel-sampah-sitemap',
        ]);
        $trashed->delete();

        $response = $this->get(route('sitemap'))->assertOk();
        $xml = simplexml_load_string((string) $response->getContent());
        $this->assertNotFalse($xml);

        $locs = [];
        foreach ($xml->url as $url) {
            $locs[] = (string) $url->loc;
        }

        $this->assertContains('https://portal.example.com/', $locs);
        $this->assertContains('https://portal.example.com/kebijakan-privasi', $locs);
        $this->assertContains('https://portal.example.com/hapus-data', $locs);
        $this->assertContains('https://portal.example.com/artikel/'.$published->slug, $locs);
        $this->assertNotContains('https://portal.example.com/artikel/artikel-draft-sitemap', $locs);
        $this->assertNotContains('https://portal.example.com/artikel/artikel-masa-depan-sitemap', $locs);
        $this->assertNotContains('https://portal.example.com/artikel/artikel-sampah-sitemap', $locs);
    }
}
