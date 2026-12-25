<?php

namespace Tests\Feature;

use App\Enums\AdPlacement;
use App\Enums\UserPermission;
use App\Livewire\Admin\ActivityLogs;
use App\Livewire\Admin\Advertisements;
use App\Models\Advertisement;
use App\Models\User;
use App\Services\Advertisement\AdvertisementContract;
use Database\Seeders\AdvertisementSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdvertisementManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(Advertisement::CACHE_KEY);
    }

    public function test_guests_and_unauthorized_users_cannot_access_advertisements_page(): void
    {
        $this->get(route('admin.advertisements.index'))
            ->assertRedirect(route('admin.login'));

        $this->seed(RolePermissionSeeder::class);

        $noRole = User::factory()->create();
        $this->actingAs($noRole)
            ->get(route('admin.advertisements.index'))
            ->assertForbidden();

        $creator = User::factory()->creator()->create();
        $this->actingAs($creator)
            ->get(route('admin.advertisements.index'))
            ->assertForbidden();
    }

    public function test_granular_permissions_and_no_laravel_branding_are_enforced(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(AdvertisementSeeder::class);

        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)
            ->get(route('admin.advertisements.index'))
            ->assertOk()
            ->assertSee('Manajemen Iklan')
            ->assertSee('Status 5 Posisi Iklan Halaman Utama')
            ->assertSee('Tambah Iklan')
            ->assertSee('aria-label="Sembunyikan iklan"', false)
            ->assertSee('aria-label="Edit iklan"', false)
            ->assertSee('aria-label="Hapus iklan"', false)
            ->assertSee('confirmLivewireAction', false)
            ->assertSee('confirmLivewireDelete', false);

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());

        // View-only user cannot see mutation buttons or call mutation methods
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(UserPermission::ViewAds->value);

        $ad = Advertisement::query()->firstOrFail();

        $this->actingAs($viewer)
            ->get(route('admin.advertisements.index'))
            ->assertOk()
            ->assertDontSee('Tambah Iklan')
            ->assertDontSee('aria-label="Edit iklan"', false)
            ->assertDontSee('aria-label="Hapus iklan"', false);

        Livewire::test(Advertisements::class)
            ->call('openCreateModal')
            ->assertForbidden();

        Livewire::test(Advertisements::class)
            ->call('openEditModal', $ad->id)
            ->assertForbidden();

        Livewire::test(Advertisements::class)
            ->call('toggleStatus', $ad->id)
            ->assertForbidden();

        Livewire::test(Advertisements::class)
            ->call('deleteAdvertisement', $ad->id)
            ->assertForbidden();
    }

    public function test_admin_can_create_edit_toggle_and_delete_advertisement_with_banner_and_link(): void
    {
        Storage::fake(Advertisement::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $banner = UploadedFile::fake()->image('promo-banner.png', 1200, 120);

        Livewire::test(Advertisements::class)
            ->call('openCreateModal', AdPlacement::Banner->value)
            ->set('title', 'Promo Kampus Merdeka')
            ->set('sponsor_name', 'Universitas Contoh')
            ->set('badge_label', 'Sponsor')
            ->set('description', 'Pendaftaran beasiswa gelombang pertama dibuka.')
            ->set('alt_text', 'Banner Promo Beasiswa Kampus Merdeka')
            ->set('link_url', 'https://sponsor.example.com/beasiswa')
            ->set('cta_text', 'Daftar Sekarang')
            ->set('priority', 10)
            ->set('open_in_new_tab', true)
            ->set('is_sponsored', true)
            ->set('show_label', true)
            ->set('is_active', true)
            ->set('bannerFile', $banner)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('swal-notify', icon: 'success', title: 'Berhasil', text: 'Iklan baru berhasil ditambahkan.');

        $ad = Advertisement::query()->firstOrFail();
        $this->assertSame(AdPlacement::Banner, $ad->placement);
        $this->assertSame('Promo Kampus Merdeka', $ad->title);
        $this->assertSame('https://sponsor.example.com/beasiswa', $ad->link_url);
        $this->assertNotNull($ad->banner_path);
        Storage::disk(Advertisement::STORAGE_DISK)->assertExists($ad->banner_path);

        // Activity log recorded in English and rendered in Indonesian
        $activity = Activity::query()
            ->where('log_name', 'advertisements')
            ->where('subject_id', $ad->id)
            ->first();
        $this->assertNotNull($activity);
        $this->assertSame('Created advertisement "Promo Kampus Merdeka".', $activity->description);

        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin);
        Livewire::test(ActivityLogs::class)
            ->assertSee('Iklan')
            ->assertSee('Promo Kampus Merdeka');

        // Back to admin for banner stream, click tracking, update, toggle, and delete
        $this->actingAs($admin);

        // Public banner endpoint streams image with strict security & caching headers
        $bannerResponse = $this->get(route('ads.banner', ['advertisement' => $ad->id]));
        $bannerResponse->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; sandbox");

        $etag = $bannerResponse->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->get(route('ads.banner', ['advertisement' => $ad->id]), [
            'If-None-Match' => $etag,
        ])->assertStatus(304);

        // Public homepage renders banner image, badge, sponsor link, and CTA
        $homeHtml = $this->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('Banner Promo Beasiswa Kampus Merdeka', $homeHtml);
        $this->assertStringContainsString('Sponsor', $homeHtml);
        $this->assertStringContainsString('Daftar Sekarang', $homeHtml);
        $this->assertStringContainsString('sponsored', $homeHtml);
        $this->assertStringContainsString(route('ads.click', ['advertisement' => $ad->id]), $homeHtml);

        // Click route increments clicks_count and redirects safely
        $this->get(route('ads.click', ['advertisement' => $ad->id]))
            ->assertRedirect('https://sponsor.example.com/beasiswa')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $ad->refresh();
        $this->assertSame(1, $ad->clicks_count);

        // Replace banner -> old file removed
        $oldPath = $ad->banner_path;
        $newBanner = UploadedFile::fake()->image('promo-v2.webp', 1200, 120);

        Livewire::test(Advertisements::class)
            ->call('openEditModal', $ad->id)
            ->set('title', 'Promo Kampus V2')
            ->set('bannerFile', $newBanner)
            ->call('save')
            ->assertHasNoErrors();

        $ad->refresh();
        $this->assertSame('Promo Kampus V2', $ad->title);
        $this->assertNotSame($oldPath, $ad->banner_path);
        Storage::disk(Advertisement::STORAGE_DISK)->assertMissing($oldPath);
        Storage::disk(Advertisement::STORAGE_DISK)->assertExists($ad->banner_path);

        // Toggle inactive -> hidden from guests on banner, click, and homepage
        Livewire::test(Advertisements::class)
            ->call('toggleStatus', $ad->id)
            ->assertDispatched('swal-notify');

        $ad->refresh();
        $this->assertFalse($ad->is_active);

        auth()->logout();
        $this->get(route('ads.banner', ['advertisement' => $ad->id]))->assertNotFound();
        $this->get(route('ads.click', ['advertisement' => $ad->id]))->assertNotFound();
        $this->get(route('home'))->assertOk()->assertDontSee('Promo Kampus V2');

        // Authorized admin can still preview inactive banner
        $this->actingAs($admin);
        $this->get(route('ads.banner', ['advertisement' => $ad->id]))->assertOk();

        // Remove banner explicitly
        $secondPath = $ad->banner_path;
        Livewire::test(Advertisements::class)
            ->call('openEditModal', $ad->id)
            ->call('markRemoveBanner')
            ->call('save')
            ->assertHasNoErrors();

        $ad->refresh();
        $this->assertNull($ad->banner_path);
        Storage::disk(Advertisement::STORAGE_DISK)->assertMissing($secondPath);

        // Upload another banner then delete the ad -> file is cleaned up
        $thirdBanner = UploadedFile::fake()->image('promo-v3.png', 800, 120);
        Livewire::test(Advertisements::class)
            ->call('openEditModal', $ad->id)
            ->set('bannerFile', $thirdBanner)
            ->call('save')
            ->assertHasNoErrors();

        $ad->refresh();
        $thirdPath = $ad->banner_path;
        Storage::disk(Advertisement::STORAGE_DISK)->assertExists($thirdPath);

        Livewire::test(Advertisements::class)
            ->call('deleteAdvertisement', $ad->id)
            ->assertDispatched('swal-notify');

        $this->assertDatabaseMissing('advertisements', ['id' => $ad->id]);
        Storage::disk(Advertisement::STORAGE_DISK)->assertMissing($thirdPath);
    }

    public function test_homepage_layout_adapts_cleanly_when_ads_are_hidden(): void
    {
        // Case 1: Zero active ads -> clean 2-column editorial layout, no ad placeholders, expanded search
        $noAdsResponse = $this->get(route('home'))->assertOk();
        $noAdsResponse
            ->assertSee('pub-grid-right', false)
            ->assertDontSee('pub-grid-both', false)
            ->assertSee('lg:max-w-xl', false)
            ->assertSee('Artikel Lainnya')
            ->assertDontSee('Banner iklan utama', false)
            ->assertDontSee('Ruang Iklan')
            ->assertDontSee('Iklan Kiri')
            ->assertDontSee('Iklan / Gambar')
            ->assertDontSee('Ruang Promosi');

        // Case 2: Only right rail ad active (left rail hidden) -> still clean 2-column pub-grid-right
        $rightAd = Advertisement::factory()->forPlacement(AdPlacement::RightRailTop)->create([
            'title' => 'Sponsor Samping Kanan',
            'is_active' => true,
        ]);

        $this->get(route('home'))->assertOk()
            ->assertSee('pub-grid-right', false)
            ->assertDontSee('pub-grid-both', false)
            ->assertSee('Sponsor Samping Kanan')
            ->assertDontSee('Iklan Kiri');

        // Case 3: Left rail enabled too -> switches cleanly to 3-column pub-grid-both
        Advertisement::factory()->forPlacement(AdPlacement::LeftRail)->create([
            'title' => 'Sponsor Samping Kiri',
            'is_active' => true,
        ]);

        $this->get(route('home'))->assertOk()
            ->assertSee('pub-grid-both', false)
            ->assertSee('Sponsor Samping Kiri')
            ->assertSee($rightAd->title);
    }

    public function test_schedule_and_priority_control_which_ad_renders_on_homepage(): void
    {
        Advertisement::factory()->forPlacement(AdPlacement::Banner)->create([
            'title' => 'Iklan Prioritas Rendah',
            'priority' => 1,
            'is_active' => true,
        ]);

        Advertisement::factory()->forPlacement(AdPlacement::Banner)->create([
            'title' => 'Iklan Prioritas Tinggi',
            'priority' => 10,
            'is_active' => true,
        ]);

        Advertisement::factory()->forPlacement(AdPlacement::Banner)->create([
            'title' => 'Iklan Masa Depan',
            'priority' => 99,
            'is_active' => true,
            'starts_at' => now()->addDay(),
        ]);

        Advertisement::factory()->forPlacement(AdPlacement::Banner)->create([
            'title' => 'Iklan Sudah Berakhir',
            'priority' => 100,
            'is_active' => true,
            'ends_at' => now()->subMinute(),
        ]);

        $this->get(route('home'))->assertOk()
            ->assertSee('Iklan Prioritas Tinggi')
            ->assertDontSee('Iklan Prioritas Rendah')
            ->assertDontSee('Iklan Masa Depan')
            ->assertDontSee('Iklan Sudah Berakhir');
    }

    public function test_validation_and_security_reject_invalid_urls_schedules_svg_and_trailing_php_payloads(): void
    {
        Storage::fake(Advertisement::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $svg = UploadedFile::fake()->create('xss.svg', 10, 'image/svg+xml');

        Livewire::test(Advertisements::class)
            ->call('openCreateModal')
            ->set('title', 'Uji Validasi')
            ->set('link_url', 'javascript:alert(1)')
            ->set('starts_at', '2026-12-30T10:00')
            ->set('ends_at', '2026-12-20T10:00')
            ->set('bannerFile', $svg)
            ->call('save')
            ->assertHasErrors(['link_url', 'ends_at', 'bannerFile']);

        // Valid PNG with malicious trailing PHP payload must be rejected by service uploader
        $cleanPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR2kAAAAASUVORK5CYII=');
        $tempPath = tempnam(sys_get_temp_dir(), 'ad_bad_');
        file_put_contents($tempPath, $cleanPng.'<?php system("id"); ?>');
        $maliciousUpload = new UploadedFile($tempPath, 'evil.png', 'image/png', null, true);

        try {
            app(AdvertisementContract::class)->create([
                'placement' => AdPlacement::Banner->value,
                'title' => 'Evil Banner',
            ], $maliciousUpload);

            $this->fail('Expected malicious trailing PHP payload to be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('berbahaya', $exception->getMessage());
        } finally {
            @unlink($tempPath);
        }
    }

    public function test_search_filter_reset_and_three_state_sorting_work_properly(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Advertisement::factory()->forPlacement(AdPlacement::Topbar)->create([
            'title' => 'Alpha Header',
            'priority' => 1,
            'is_active' => true,
        ]);

        Advertisement::factory()->forPlacement(AdPlacement::Banner)->inactive()->create([
            'title' => 'Zeta Banner',
            'priority' => 5,
        ]);

        $component = Livewire::test(Advertisements::class)
            ->set('search', 'Alpha');
        $tbody = Str::between($component->html(), '<tbody', '</tbody>');
        $this->assertStringContainsString('Alpha Header', $tbody);
        $this->assertStringNotContainsString('Zeta Banner', $tbody);

        $component->call('resetFilters')
            ->set('placementFilter', AdPlacement::Banner->value);
        $tbody = Str::between($component->html(), '<tbody', '</tbody>');
        $this->assertStringContainsString('Zeta Banner', $tbody);
        $this->assertStringNotContainsString('Alpha Header', $tbody);

        $component->set('placementFilter', '')
            ->set('statusFilter', 'inactive');
        $tbody = Str::between($component->html(), '<tbody', '</tbody>');
        $this->assertStringContainsString('Zeta Banner', $tbody);
        $this->assertStringNotContainsString('Alpha Header', $tbody);

        $component->call('resetFilters')
            ->call('sortByColumn', 'title')
            ->assertSet('sortBy', 'title')
            ->assertSet('sortDir', 'asc')
            ->call('sortByColumn', 'title')
            ->assertSet('sortDir', 'desc')
            ->call('sortByColumn', 'title')
            ->assertSet('sortBy', '')
            ->assertSet('sortDir', '')
            ->call('sortByColumn', 'nonexistent_column')
            ->assertSet('sortBy', '');
    }

    public function test_persistent_middleware_blocks_requests_when_permission_is_revoked(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $component = Livewire::test(Advertisements::class);

        $admin->roles()->first()?->revokePermissionTo(UserPermission::ViewAds->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component->call('resetFilters')->assertForbidden();
    }

    public function test_seeder_and_service_guards_work_cleanly(): void
    {
        $this->seed(AdvertisementSeeder::class);
        $this->seed(AdvertisementSeeder::class);

        $this->assertSame(count(AdPlacement::cases()), Advertisement::query()->count());
        $this->assertSame(0, Activity::query()->where('log_name', 'advertisements')->count());

        $service = app(AdvertisementContract::class);

        try {
            $service->create(['placement' => 'invalid_slot', 'title' => 'Test']);
            $this->fail('Expected InvalidArgumentException for invalid placement.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('tidak dikenali', $exception->getMessage());
        }

        try {
            $service->create(['placement' => AdPlacement::Banner->value, 'title' => '   ']);
            $this->fail('Expected InvalidArgumentException for empty title.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('wajib diisi', $exception->getMessage());
        }
    }
}
