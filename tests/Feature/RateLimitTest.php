<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear(md5('web-pagesip:127.0.0.1'));
    }

    public function test_public_pages_are_rate_limited_to_60_requests_per_minute(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $response = $this->get(route('home'));
            $response->assertOk()
                ->assertHeader('X-RateLimit-Limit', 60);
        }

        $blocked = $this->get(route('home'));
        $blocked->assertStatus(429)
            ->assertSee('Terlalu Banyak Permintaan')
            ->assertSee('60 permintaan per menit');
        $this->assertStringNotContainsStringIgnoringCase('laravel', $blocked->getContent());
    }

    public function test_admin_pages_share_the_60_requests_per_minute_limiter(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        for ($i = 1; $i <= 60; $i++) {
            $this->get(route('admin.dashboard'))
                ->assertOk()
                ->assertHeader('X-RateLimit-Limit', 60);
        }

        $this->get(route('admin.articles.index'))
            ->assertStatus(429)
            ->assertSee('Terlalu Banyak Permintaan');
    }

    public function test_public_image_streaming_is_not_blocked_by_the_page_rate_limiter(): void
    {
        Storage::fake(Article::STORAGE_DISK);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR2kAAAAASUVORK5CYII=');
        $filename = 'cover-'.Str::uuid().'.png';
        Storage::disk(Article::STORAGE_DISK)->put(Article::STORAGE_DIRECTORY.'/'.$filename, $pngBytes);

        $article = Article::factory()->published()->create([
            'featured_image_path' => Article::STORAGE_DIRECTORY.'/'.$filename,
            'published_at' => now()->subMinute(),
        ]);

        // Exhaust the 60/min page quota first
        for ($i = 1; $i <= 60; $i++) {
            $this->get(route('home'))->assertOk();
        }
        $this->get(route('home'))->assertStatus(429);

        // Image covers still load smoothly without returning 429
        $this->get(route('articles.cover.public', ['article' => $article->id]))
            ->assertOk();
    }

    public function test_sitemap_and_robots_are_not_blocked_by_the_page_rate_limiter(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->get(route('home'))->assertOk();
        }
        $this->get(route('home'))->assertStatus(429);

        $this->get(route('sitemap'))->assertOk();
        $this->get(route('robots'))->assertOk();
    }
}
