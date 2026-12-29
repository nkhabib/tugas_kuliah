<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(SiteSetting::CACHE_KEY);
    }

    public function test_privacy_policy_and_data_deletion_pages_render_without_laravel_branding(): void
    {
        SiteSetting::query()->create(array_merge(SiteSetting::defaults(), [
            'site_name' => 'Portal Uji',
            'contact_email' => 'privasi@example.com',
        ]));
        Cache::forget(SiteSetting::CACHE_KEY);

        $this->get(route('legal.privacy'))
            ->assertOk()
            ->assertSee('Kebijakan Privasi')
            ->assertSee('Portal Uji')
            ->assertSee('privasi@example.com')
            ->assertSee(route('legal.data-deletion'))
            ->assertDontSee('Laravel');

        $this->get(route('legal.data-deletion'))
            ->assertOk()
            ->assertSee('Petunjuk Penghapusan Data Pengguna')
            ->assertSee('Portal Uji')
            ->assertSee('privasi@example.com')
            ->assertSee('Facebook Login')
            ->assertSee(route('legal.privacy'))
            ->assertDontSee('Laravel');
    }
}
