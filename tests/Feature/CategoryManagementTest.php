<?php

namespace Tests\Feature;

use App\Enums\UserPermission;
use App\Livewire\Admin\Categories;
use App\Models\Category;
use App\Models\User;
use App\Services\Category\CategoryContract;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_unauthorized_users_cannot_access_categories_page(): void
    {
        $this->get(route('admin.categories.index'))
            ->assertRedirect(route('admin.login'));

        $this->seed(RolePermissionSeeder::class);

        $noRoleUser = User::factory()->create();
        $this->actingAs($noRoleUser)
            ->get(route('admin.categories.index'))
            ->assertForbidden();

        $customUser = User::factory()->create();
        $customUser->givePermissionTo(UserPermission::ViewArticles->value);
        $this->actingAs($customUser)
            ->get(route('admin.categories.index'))
            ->assertForbidden();
    }

    public function test_authorized_users_can_view_categories_page_without_laravel_branding(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Total Kategori')
            ->assertSee('Daftar Kategori Artikel')
            ->assertSee('Tambah Kategori');

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());

        // Creator has categories.view only by default
        $creator = User::factory()->creator()->create();
        $this->actingAs($creator)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Daftar Kategori Artikel')
            ->assertDontSee('Tambah Kategori');
    }

    public function test_view_only_user_cannot_create_edit_toggle_or_delete_categories(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $creator = User::factory()->creator()->create();
        $category = Category::factory()->create(['name' => 'Teknologi']);

        $this->actingAs($creator);

        Livewire::test(Categories::class)
            ->call('openCreateModal')
            ->assertForbidden();

        Livewire::test(Categories::class)
            ->call('openEditModal', $category->id)
            ->assertForbidden();

        Livewire::test(Categories::class)
            ->call('toggleStatus', $category->id)
            ->assertForbidden();

        Livewire::test(Categories::class)
            ->call('deleteCategory', $category->id)
            ->assertForbidden();

        // User with create/delete but without categories.edit cannot toggle status or see edit/toggle buttons
        $noEditUser = User::factory()->create();
        $noEditUser->givePermissionTo([
            UserPermission::ViewCategories->value,
            UserPermission::CreateCategories->value,
            UserPermission::DeleteCategories->value,
        ]);

        $this->actingAs($noEditUser);

        Livewire::test(Categories::class)
            ->assertDontSee('aria-label="Nonaktifkan kategori"', false)
            ->assertDontSee('aria-label="Aktifkan kategori"', false)
            ->assertDontSee('aria-label="Edit kategori"', false)
            ->assertSee('aria-label="Hapus kategori"', false)
            ->call('toggleStatus', $category->id)
            ->assertForbidden();
    }

    public function test_admin_can_create_category_with_auto_slug_and_activity_is_logged(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(Categories::class)
            ->call('openCreateModal')
            ->set('name', 'Sains & Teknologi')
            ->assertSet('slug', 'sains-teknologi')
            ->set('description', 'Berita sains modern dan inovasi.')
            ->set('is_active', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showFormModal', false)
            ->assertSee("Kategori 'Sains & Teknologi' berhasil ditambahkan.")
            ->assertDispatched('swal-notify', icon: 'success', title: 'Berhasil', text: "Kategori 'Sains & Teknologi' berhasil ditambahkan.");

        $category = Category::query()->where('slug', 'sains-teknologi')->firstOrFail();
        $this->assertSame('Sains & Teknologi', $category->name);
        $this->assertSame('Berita sains modern dan inovasi.', $category->description);
        $this->assertTrue($category->is_active);

        $activity = Activity::query()
            ->where('log_name', 'categories')
            ->where('subject_id', $category->id)
            ->where('event', 'created')
            ->first();

        $this->assertNotNull($activity);
        $this->assertSame("Created category 'Sains & Teknologi'.", $activity->description);
    }

    public function test_validation_rejects_duplicate_name_duplicate_slug_and_invalid_slug(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        Category::factory()->create(['name' => 'Ekonomi', 'slug' => 'ekonomi']);

        $this->actingAs($admin);

        Livewire::test(Categories::class)
            ->call('openCreateModal')
            ->set('name', 'Ekonomi')
            ->set('slug', 'ekonomi')
            ->call('save')
            ->assertHasErrors(['name', 'slug']);

        Livewire::test(Categories::class)
            ->call('openCreateModal')
            ->set('name', '!!!')
            ->set('slug', '!!!')
            ->call('save')
            ->assertHasErrors(['slug']);
    }

    public function test_admin_can_edit_toggle_status_and_delete_category(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create([
            'name' => 'Kampus',
            'slug' => 'kampus',
            'description' => 'Info lama',
            'is_active' => true,
        ]);

        $this->actingAs($admin);

        // Edit keeping custom slug
        Livewire::test(Categories::class)
            ->call('openEditModal', $category->id)
            ->set('name', 'Dunia Kampus')
            ->set('slug', 'info-kampus')
            ->set('description', 'Informasi terbaru kampus.')
            ->set('is_active', false)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee("Kategori 'Dunia Kampus' berhasil diperbarui.");

        $fresh = $category->fresh();
        $this->assertSame('Dunia Kampus', $fresh->name);
        $this->assertSame('info-kampus', $fresh->slug);
        $this->assertFalse($fresh->is_active);

        // Toggle status uses SweetAlert2 confirmation and updates status once confirmed
        Livewire::test(Categories::class)
            ->assertSee('aria-label="Aktifkan kategori"', false)
            ->assertSee('confirmLivewireAction($wire, \'toggleStatus\'', false)
            ->assertSee('data-confirm-title="Aktifkan Kategori?"', false)
            ->assertSee('data-confirm-button="Ya, Aktifkan"', false)
            ->assertSee('aria-label="Edit kategori"', false)
            ->assertSee('aria-label="Hapus kategori"', false)
            ->call('toggleStatus', $category->id)
            ->assertSee("Kategori 'Dunia Kampus' berhasil diaktifkan.")
            ->assertSee('aria-label="Nonaktifkan kategori"', false)
            ->assertSee('data-confirm-title="Nonaktifkan Kategori?"', false)
            ->assertSee('data-confirm-button="Ya, Nonaktifkan"', false);

        $this->assertTrue($category->fresh()->is_active);

        // Delete category
        Livewire::test(Categories::class)
            ->call('deleteCategory', $category->id)
            ->assertSee("Kategori 'Dunia Kampus' berhasil dihapus.");

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'categories')
                ->where('subject_id', $category->id)
                ->where('event', 'deleted')
                ->exists()
        );
    }

    public function test_search_status_filter_and_reset_filters_work(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        Category::factory()->create(['name' => 'Olahraga', 'slug' => 'olahraga', 'description' => 'Liputan pertandingan', 'is_active' => true]);
        Category::factory()->inactive()->create(['name' => 'Arsip Lama', 'slug' => 'arsip-lama', 'description' => 'Konten historis']);

        $this->actingAs($admin);

        Livewire::test(Categories::class)
            ->set('search', 'pertandingan')
            ->assertSee('Olahraga')
            ->assertDontSee('Arsip Lama')
            ->set('search', '')
            ->set('statusFilter', 'inactive')
            ->assertSee('Arsip Lama')
            ->assertDontSee('Olahraga')
            ->call('resetFilters')
            ->assertSet('search', '')
            ->assertSet('statusFilter', '')
            ->assertSet('sortBy', '')
            ->assertSet('sortDir', '')
            ->assertSee('Olahraga')
            ->assertSee('Arsip Lama');
    }

    public function test_clicking_table_headers_cycles_sort_asc_desc_and_unsorted(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();

        Category::factory()->create([
            'name' => 'Charlie',
            'slug' => 'alfa-slug',
            'is_active' => true,
            'created_at' => now()->subDays(2),
        ]);
        Category::factory()->inactive()->create([
            'name' => 'Alpha',
            'slug' => 'charlie-slug',
            'created_at' => now()->subDays(3),
        ]);
        Category::factory()->create([
            'name' => 'Bravo',
            'slug' => 'bravo-slug',
            'is_active' => true,
            'created_at' => now()->subDay(),
        ]);

        $this->actingAs($admin);

        // Name: asc -> desc -> default (newest first)
        Livewire::test(Categories::class)
            ->call('sortByColumn', 'name')
            ->assertSet('sortBy', 'name')
            ->assertSet('sortDir', 'asc')
            ->assertSeeInOrder(['Alpha', 'Bravo', 'Charlie'])
            ->call('sortByColumn', 'name')
            ->assertSet('sortBy', 'name')
            ->assertSet('sortDir', 'desc')
            ->assertSeeInOrder(['Charlie', 'Bravo', 'Alpha'])
            ->call('sortByColumn', 'name')
            ->assertSet('sortBy', '')
            ->assertSet('sortDir', '')
            ->assertSeeInOrder(['Bravo', 'Charlie', 'Alpha']);

        // Slug: asc -> desc
        Livewire::test(Categories::class)
            ->call('sortByColumn', 'slug')
            ->assertSet('sortBy', 'slug')
            ->assertSet('sortDir', 'asc')
            ->assertSeeInOrder(['alfa-slug', 'bravo-slug', 'charlie-slug'])
            ->call('sortByColumn', 'slug')
            ->assertSet('sortBy', 'slug')
            ->assertSet('sortDir', 'desc')
            ->assertSeeInOrder(['charlie-slug', 'bravo-slug', 'alfa-slug']);

        // Status: asc (inactive first) -> desc (active first)
        Livewire::test(Categories::class)
            ->call('sortByColumn', 'is_active')
            ->assertSet('sortBy', 'is_active')
            ->assertSet('sortDir', 'asc')
            ->assertSeeInOrder(['Alpha', 'Bravo', 'Charlie'])
            ->call('sortByColumn', 'is_active')
            ->assertSet('sortBy', 'is_active')
            ->assertSet('sortDir', 'desc')
            ->assertSeeInOrder(['Bravo', 'Charlie', 'Alpha']);

        // Invalid column is safely ignored
        Livewire::test(Categories::class)
            ->call('sortByColumn', 'id; DROP TABLE categories;--')
            ->assertSet('sortBy', '')
            ->assertSet('sortDir', '');
    }

    public function test_livewire_persistent_middleware_blocks_requests_when_permission_is_revoked(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->creator()->create();
        $this->actingAs($user);

        $component = Livewire::test(Categories::class);

        $user->roles()->first()?->revokePermissionTo(UserPermission::ViewCategories->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component->call('resetFilters')->assertForbidden();
    }

    public function test_category_service_enforces_invariants_directly_and_seeder_skips_activity_log(): void
    {
        $this->seed(CategorySeeder::class);

        $this->assertDatabaseHas('categories', ['slug' => 'berita-utama']);
        $this->assertSame(0, Activity::query()->where('log_name', 'categories')->count());

        $service = app(CategoryContract::class);

        try {
            $service->create(['name' => '   ', 'slug' => 'kosong']);
            $this->fail('Expected empty category name to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('wajib diisi', $exception->getMessage());
        }

        try {
            $service->create(['name' => 'Berita Utama']);
            $this->fail('Expected duplicate category name to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('sudah digunakan', $exception->getMessage());
        }

        $category = Category::query()->where('slug', 'teknologi')->firstOrFail();

        try {
            $service->update($category, ['name' => 'Teknologi Baru', 'slug' => 'berita-utama']);
            $this->fail('Expected duplicate category slug on update to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Slug', $exception->getMessage());
        }
    }
}
