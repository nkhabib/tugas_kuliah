<?php

namespace Tests\Feature;

use App\Enums\UserPermission;
use App\Livewire\Admin\ActivityLogs;
use App\Livewire\Admin\Settings;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\SiteSetting\SiteSettingContract;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SiteSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SiteSettingManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(SiteSetting::CACHE_KEY);
    }

    public function test_guests_and_unauthorized_users_cannot_access_settings_page(): void
    {
        $this->get(route('admin.settings.index'))
            ->assertRedirect(route('admin.login'));

        $this->seed(RolePermissionSeeder::class);

        $noRoleUser = User::factory()->create();
        $this->actingAs($noRoleUser)
            ->get(route('admin.settings.index'))
            ->assertForbidden();

        $creator = User::factory()->creator()->create();
        $this->actingAs($creator)
            ->get(route('admin.settings.index'))
            ->assertForbidden();
    }

    public function test_authorized_users_can_view_settings_page_without_laravel_branding(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Konfigurasi Website')
            ->assertSee('Identitas & Logo', false)
            ->assertSee('Kontak & Alamat', false)
            ->assertSee('Footer & Sosial Media', false)
            ->assertSee('SEO Dasar')
            ->assertSee('Simpan Konfigurasi')
            ->assertDontSee('wire:model.live', false);

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());

        // User with settings.view only cannot see save button or execute mutations
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(UserPermission::ViewSettings->value);

        $this->actingAs($viewer)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('akses lihat saja')
            ->assertDontSee('Simpan Konfigurasi');

        Livewire::test(Settings::class)
            ->set('site_name', 'Should Fail')
            ->call('save')
            ->assertForbidden();

        Livewire::test(Settings::class)
            ->call('removeAsset', 'logo')
            ->assertForbidden();
    }

    public function test_admin_can_update_all_settings_and_changes_are_logged_and_cached(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(Settings::class)
            ->set('site_name', 'Warta Nusantara')
            ->set('tagline', 'Suara Independen Hari Ini')
            ->set('description', 'Portal berita independen untuk masyarakat luas.')
            ->set('contact_email', 'redaksi@wartanusantara.id')
            ->set('contact_phone', '(021) 777-8899')
            ->set('whatsapp_number', '081234567890')
            ->set('operational_hours', 'Senin - Jumat, 08:00 - 17:00 WIB')
            ->set('address', 'Jl. Merdeka No. 45, Jakarta Pusat')
            ->set('maps_url', 'https://maps.google.com/?q=-6.175392,106.827153')
            ->set('footer_text', 'Informasi resmi redaksi Warta Nusantara.')
            ->set('copyright_text', '© {year} Warta Nusantara Media.')
            ->set('social_facebook', 'https://facebook.com/wartanusantara')
            ->set('social_instagram', 'https://instagram.com/wartanusantara')
            ->set('social_x', 'https://x.com/wartanusantara')
            ->set('social_youtube', 'https://youtube.com/@wartanusantara')
            ->set('social_tiktok', 'https://tiktok.com/@wartanusantara')
            ->set('social_linkedin', 'https://linkedin.com/company/wartanusantara')
            ->set('meta_title', 'Warta Nusantara - Berita Terkini')
            ->set('meta_description', 'Baca berita dan artikel terbaru dari Warta Nusantara.')
            ->set('meta_keywords', 'warta, berita, nusantara')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('swal-notify', icon: 'success', title: 'Berhasil', text: 'Konfigurasi website berhasil disimpan.');

        $setting = SiteSetting::query()->firstOrFail();
        $this->assertSame('Warta Nusantara', $setting->site_name);
        $this->assertSame('redaksi@wartanusantara.id', $setting->contact_email);
        $this->assertSame('Jl. Merdeka No. 45, Jakarta Pusat', $setting->address);

        $activity = Activity::query()
            ->where('log_name', 'settings')
            ->where('subject_id', $setting->id)
            ->first();

        $this->assertNotNull($activity);
        $this->assertSame('Initialized website settings.', $activity->description);

        // Public service returns fresh cached data
        $publicData = app(SiteSettingContract::class)->getPublicData();
        $this->assertSame('Warta Nusantara', $publicData['branding']['site_name']);
        $this->assertSame('https://wa.me/6281234567890', $publicData['contact']['whatsapp_url']);
        $this->assertCount(6, $publicData['social']);
        $this->assertSame('© '.now()->year.' Warta Nusantara Media.', $publicData['footer']['copyright']);

        // Activity log viewer renders Indonesian label for settings
        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin);

        Livewire::test(ActivityLogs::class)
            ->assertSee('Konfigurasi Website');
    }

    public function test_admin_can_upload_replace_and_remove_logo_dark_logo_and_icon(): void
    {
        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $logo = UploadedFile::fake()->image('logo.png', 200, 60);
        $logoDark = UploadedFile::fake()->image('logo-dark.png', 200, 60);
        $icon = UploadedFile::fake()->image('icon.png', 64, 64);

        Livewire::test(Settings::class)
            ->set('site_name', 'Portal Visual')
            ->set('logoFile', $logo)
            ->set('logoDarkFile', $logoDark)
            ->set('iconFile', $icon)
            ->call('save')
            ->assertHasNoErrors();

        $setting = SiteSetting::query()->firstOrFail();
        $this->assertNotNull($setting->logo_path);
        $this->assertNotNull($setting->logo_dark_path);
        $this->assertNotNull($setting->icon_path);

        Storage::disk('local')->assertExists($setting->logo_path);
        Storage::disk('local')->assertExists($setting->logo_dark_path);
        Storage::disk('local')->assertExists($setting->icon_path);

        // Serve from private storage via application route with security & cache headers
        $assetResponse = $this->get(route('site-assets.show', ['asset' => 'logo']));
        $assetResponse->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $etag = $assetResponse->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->get(route('site-assets.show', ['asset' => 'logo']), [
            'If-None-Match' => $etag,
        ])->assertStatus(304);

        $this->get('/site-assets/unknown')->assertNotFound();

        $oldLogoPath = $setting->logo_path;

        // Replace main logo -> old file should be deleted
        $newLogo = UploadedFile::fake()->image('logo-new.webp', 240, 80);
        Livewire::test(Settings::class)
            ->set('logoFile', $newLogo)
            ->call('save')
            ->assertHasNoErrors();

        $setting->refresh();
        $this->assertNotSame($oldLogoPath, $setting->logo_path);
        Storage::disk('local')->assertMissing($oldLogoPath);
        Storage::disk('local')->assertExists($setting->logo_path);

        // Remove dark logo
        $oldDarkPath = $setting->logo_dark_path;
        Livewire::test(Settings::class)
            ->call('removeAsset', 'logo_dark')
            ->assertDispatched('swal-notify', icon: 'success', title: 'Berhasil', text: 'Logo mode gelap berhasil dihapus.');

        $setting->refresh();
        $this->assertNull($setting->logo_dark_path);
        Storage::disk('local')->assertMissing($oldDarkPath);
        $this->get(route('site-assets.show', ['asset' => 'logo_dark']))->assertNotFound();
    }

    public function test_validation_rejects_invalid_urls_emails_and_svg_uploads_and_switches_error_tab(): void
    {
        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $fakeSvg = UploadedFile::fake()->create('malicious.svg', 10, 'image/svg+xml');

        Livewire::test(Settings::class)
            ->set('activeTab', 'branding')
            ->set('site_name', 'Portal Aman')
            ->set('contact_email', 'bukan-email')
            ->set('maps_url', 'javascript:alert(1)')
            ->set('social_facebook', 'ftp://invalid.example.com')
            ->call('save')
            ->assertHasErrors(['contact_email', 'maps_url', 'social_facebook'])
            ->assertSet('activeTab', 'contact');

        Livewire::test(Settings::class)
            ->set('logoFile', $fakeSvg)
            ->set('iconFile', $fakeSvg)
            ->call('save')
            ->assertHasErrors(['logoFile', 'iconFile'])
            ->assertSet('activeTab', 'branding');
    }

    public function test_public_frontend_displays_saved_settings_without_laravel_branding(): void
    {
        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);

        $service = app(SiteSettingContract::class);
        $setting = $service->update([
            'site_name' => 'Berita Kampusku',
            'tagline' => 'Informasi Akademik Terkini',
            'description' => 'Pusat informasi dan artikel akademik terpercaya.',
            'contact_email' => 'info@kampusku.test',
            'contact_phone' => '024-5551234',
            'whatsapp_number' => '081299998888',
            'operational_hours' => 'Senin - Sabtu, 08:00 - 16:00 WIB',
            'address' => 'Jl. Pendidikan No. 10, Semarang',
            'maps_url' => 'https://maps.google.com/?q=semarang',
            'footer_text' => 'Dikelola oleh tim redaksi Berita Kampusku.',
            'copyright_text' => '© {year} Berita Kampusku.',
            'social_instagram' => 'https://instagram.com/beritakampusku',
            'meta_title' => 'Berita Kampusku Official',
            'meta_description' => 'Portal berita resmi kampus.',
            'meta_keywords' => 'kampus, berita, mahasiswa',
        ], [
            'logo' => UploadedFile::fake()->image('brand-logo.png', 180, 50),
            'icon' => UploadedFile::fake()->image('brand-icon.png', 64, 64),
        ]);

        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Berita Kampusku')
            ->assertSee('Informasi Akademik Terkini')
            ->assertSee('Pusat informasi dan artikel akademik terpercaya.')
            ->assertSee('info@kampusku.test')
            ->assertSee('024-5551234')
            ->assertSee('https://wa.me/6281299998888', false)
            ->assertSee('Jl. Pendidikan No. 10, Semarang')
            ->assertSee('https://maps.google.com/?q=semarang', false)
            ->assertSee('Dikelola oleh tim redaksi Berita Kampusku.')
            ->assertSee('© '.now()->year.' Berita Kampusku.')
            ->assertSee('https://instagram.com/beritakampusku', false)
            ->assertSee('Berita Kampusku Official')
            ->assertSee('Portal berita resmi kampus.')
            ->assertSee($setting->logoUrl(), false)
            ->assertSee($setting->iconUrl(), false)
            ->assertDontSee('/storage/settings/', false);

        $this->get($setting->logoUrl())->assertOk();
        $this->get($setting->iconUrl())->assertOk();

        $visibleContent = strip_tags((string) preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $response->getContent()));
        $this->assertStringNotContainsStringIgnoringCase('laravel', $visibleContent);

        // Admin sidebar & favicon also reflect updated settings
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Berita Kampusku')
            ->assertSee($setting->iconUrl(), false);
    }

    public function test_livewire_persistent_middleware_blocks_requests_when_permission_is_revoked(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $component = Livewire::test(Settings::class);

        $admin->roles()->first()?->revokePermissionTo(UserPermission::ViewSettings->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component->call('switchTab', 'contact')->assertForbidden();
    }

    public function test_seeder_and_service_guards_work_cleanly(): void
    {
        $this->seed(SiteSettingSeeder::class);

        $this->assertSame(1, SiteSetting::query()->count());
        $this->assertSame(0, Activity::query()->where('log_name', 'settings')->count());

        $service = app(SiteSettingContract::class);

        try {
            $service->update(['site_name' => '   ']);
            $this->fail('Expected empty site_name to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('wajib diisi', $exception->getMessage());
        }

        try {
            $service->removeAsset('unknown');
            $this->fail('Expected unknown asset key to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('tidak dikenali', $exception->getMessage());
        }
    }
}
