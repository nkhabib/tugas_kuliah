<?php

namespace Tests\Feature;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Admin\Users;
use App\Models\User;
use App\Services\User\UserContract;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_unauthorized_users_cannot_access_users_page(): void
    {
        $this->get(route('admin.users.index'))
            ->assertRedirect(route('admin.login'));

        $this->seed(RolePermissionSeeder::class);

        $creator = User::factory()->creator()->create();
        $this->actingAs($creator)
            ->get(route('admin.users.index'))
            ->assertForbidden();

        $noRoleUser = User::factory()->create();
        $this->actingAs($noRoleUser)
            ->get(route('admin.users.index'))
            ->assertForbidden();
    }

    public function test_users_with_view_permission_can_access_page_without_laravel_branding(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Total User')
            ->assertSee('Daftar User')
            ->assertSee('Tambah User');

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());

        $directViewer = User::factory()->creator()->create();
        $directViewer->givePermissionTo(UserPermission::ViewUsers->value);

        $this->actingAs($directViewer)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Daftar User')
            ->assertDontSee('Tambah User')
            ->assertDontSee('aria-label="Edit user"', false)
            ->assertDontSee('aria-label="Hapus user"', false);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('aria-label="Edit user"', false);
    }

    public function test_view_only_user_cannot_create_edit_or_delete_users(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $viewer = User::factory()->creator()->create();
        $viewer->givePermissionTo(UserPermission::ViewUsers->value);
        $target = User::factory()->creator()->create();

        $this->actingAs($viewer);

        Livewire::test(Users::class)
            ->call('openCreateModal')
            ->assertForbidden();

        Livewire::test(Users::class)
            ->call('openEditModal', $target->id)
            ->assertForbidden();

        Livewire::test(Users::class)
            ->call('deleteUser', $target->id)
            ->assertForbidden();
    }

    public function test_admin_can_create_non_super_admin_user_and_activity_is_logged(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(Users::class)
            ->call('openCreateModal')
            ->set('name', 'Budi Penulis')
            ->set('email', 'BUDI@example.com')
            ->set('role', UserRole::Creator->value)
            ->set('password', 'Secret123')
            ->set('password_confirmation', 'Secret123')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showFormModal', false)
            ->assertSee("User 'Budi Penulis' berhasil ditambahkan.")
            ->assertDispatched('swal-notify', icon: 'success', title: 'Berhasil', text: "User 'Budi Penulis' berhasil ditambahkan.");

        $created = User::query()->where('email', 'budi@example.com')->firstOrFail();
        $this->assertSame('Budi Penulis', $created->name);
        $this->assertTrue($created->hasRole(UserRole::Creator->value));
        $this->assertTrue(Hash::check('Secret123', $created->password));

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'users')
                ->where('subject_id', $created->id)
                ->where('event', 'access_updated')
                ->exists()
        );
    }

    public function test_cannot_create_or_promote_user_to_super_admin_role(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $superAdmin = User::factory()->superAdmin()->create();
        $creator = User::factory()->creator()->create();

        $this->actingAs($superAdmin);

        Livewire::test(Users::class)
            ->call('openCreateModal')
            ->set('name', 'Unauthorized Root')
            ->set('email', 'root2@example.com')
            ->set('role', UserRole::SuperAdmin->value)
            ->set('password', 'Secret123')
            ->set('password_confirmation', 'Secret123')
            ->call('save')
            ->assertHasErrors(['role']);

        $this->assertDatabaseMissing('users', ['email' => 'root2@example.com']);

        Livewire::test(Users::class)
            ->call('openEditModal', $creator->id)
            ->set('role', UserRole::SuperAdmin->value)
            ->call('save')
            ->assertHasErrors(['role']);

        $this->assertFalse($creator->fresh()->isSuperAdmin());
    }

    public function test_admin_can_edit_non_super_admin_user_preserving_or_rotating_password(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->creator()->create([
            'name' => 'Penulis Lama',
            'email' => 'lama@example.com',
            'password' => 'Initial123',
        ]);
        $creator->createToken('mobile-app');

        $this->actingAs($admin);

        // Edit without changing password
        Livewire::test(Users::class)
            ->call('openEditModal', $creator->id)
            ->set('name', 'Penulis Baru')
            ->set('email', 'BARU@example.com')
            ->set('role', UserRole::Admin->value)
            ->set('password', '')
            ->set('password_confirmation', '')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee("Data user 'Penulis Baru' berhasil diperbarui.");

        $fresh = $creator->fresh();
        $this->assertSame('Penulis Baru', $fresh->name);
        $this->assertSame('baru@example.com', $fresh->email);
        $this->assertNull($fresh->email_verified_at);
        $this->assertTrue($fresh->hasRole(UserRole::Admin->value));
        $this->assertTrue(Hash::check('Initial123', $fresh->password));
        $this->assertSame(1, $fresh->tokens()->count());

        // Edit with password rotation revokes tokens
        Livewire::test(Users::class)
            ->call('openEditModal', $creator->id)
            ->set('password', 'Rotated456')
            ->set('password_confirmation', 'Rotated456')
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $creator->fresh();
        $this->assertTrue(Hash::check('Rotated456', $fresh->password));
        $this->assertSame(0, $fresh->tokens()->count());
    }

    public function test_super_admin_account_cannot_be_edited_or_deleted(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Owner Utama']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin);

        Livewire::test(Users::class)
            ->assertSee('Owner Utama')
            ->assertSee('Dilindungi')
            ->call('openEditModal', $superAdmin->id)
            ->assertSet('showFormModal', false)
            ->assertSee('Akun Super Admin dilindungi dan tidak dapat diubah melalui menu ini.')
            ->call('deleteUser', $superAdmin->id)
            ->assertSee('Akun Super Admin dilindungi dan tidak dapat dihapus.');

        $this->assertDatabaseHas('users', ['id' => $superAdmin->id]);

        // Also protected even when actor is another Super Admin
        $secondSuperAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($secondSuperAdmin);

        Livewire::test(Users::class)
            ->call('openEditModal', $superAdmin->id)
            ->assertSet('showFormModal', false)
            ->call('deleteUser', $superAdmin->id)
            ->assertSee('Akun Super Admin dilindungi dan tidak dapat dihapus.');

        $this->assertDatabaseHas('users', ['id' => $superAdmin->id]);
    }

    public function test_admin_can_delete_other_user_and_cannot_delete_self(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->creator()->create(['name' => 'Hapus Saya']);
        $creator->createToken('api-token');

        $this->actingAs($admin);

        Livewire::test(Users::class)
            ->call('deleteUser', $admin->id)
            ->assertSee('Anda tidak dapat menghapus akun Anda sendiri.');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        Livewire::test(Users::class)
            ->call('deleteUser', $creator->id)
            ->assertSee("User 'Hapus Saya' berhasil dihapus.");

        $this->assertDatabaseMissing('users', ['id' => $creator->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $creator->id]);
    }

    public function test_search_role_filter_sort_and_reset_filters_work(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create(['name' => 'Admin Alfa']);
        User::factory()->creator()->create(['name' => 'Zara Reporter', 'email' => 'zara@example.com']);
        $customRole = Role::create(['name' => 'editor', 'guard_name' => 'web']);
        $editor = User::factory()->create(['name' => 'Andi Editor', 'email' => 'andi@example.com']);
        $editor->assignRole($customRole);

        $this->actingAs($admin);

        Livewire::test(Users::class)
            ->set('search', 'zara@example.com')
            ->assertSee('Zara Reporter')
            ->assertDontSee('Andi Editor')
            ->set('search', '')
            ->set('roleFilter', 'editor')
            ->assertSee('Andi Editor')
            ->assertDontSee('Zara Reporter')
            ->call('resetFilters')
            ->assertSet('search', '')
            ->assertSet('roleFilter', '')
            ->assertSet('sortBy', '')
            ->assertSet('sortDir', '')
            ->assertSee('Zara Reporter')
            ->assertSee('Andi Editor');
    }

    public function test_clicking_table_headers_cycles_sort_asc_desc_and_unsorted(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $superAdmin = User::factory()->superAdmin()->create([
            'name' => 'Charlie Root',
            'created_at' => now()->subDays(2),
        ]);
        $admin = User::factory()->admin()->create([
            'name' => 'Alice Admin',
            'created_at' => now()->subDays(3),
        ]);
        User::factory()->creator()->create([
            'name' => 'Bob Creator',
            'created_at' => now()->subDay(),
        ]);

        $this->actingAs($admin);

        // Name: asc -> desc -> unsorted (default newest first)
        Livewire::test(Users::class)
            ->call('sortByColumn', 'name')
            ->assertSet('sortBy', 'name')
            ->assertSet('sortDir', 'asc')
            ->assertSeeInOrder(['Alice Admin', 'Bob Creator', 'Charlie Root'])
            ->call('sortByColumn', 'name')
            ->assertSet('sortBy', 'name')
            ->assertSet('sortDir', 'desc')
            ->assertSeeInOrder(['Charlie Root', 'Bob Creator', 'Alice Admin'])
            ->call('sortByColumn', 'name')
            ->assertSet('sortBy', '')
            ->assertSet('sortDir', '')
            ->assertSeeInOrder(['Bob Creator', 'Charlie Root', 'Alice Admin']);

        // Role: asc (admin, creator, super_admin) -> desc
        Livewire::test(Users::class)
            ->call('sortByColumn', 'role')
            ->assertSet('sortBy', 'role')
            ->assertSet('sortDir', 'asc')
            ->assertSeeInOrder(['Alice Admin', 'Bob Creator', 'Charlie Root'])
            ->call('sortByColumn', 'role')
            ->assertSet('sortBy', 'role')
            ->assertSet('sortDir', 'desc')
            ->assertSeeInOrder(['Charlie Root', 'Bob Creator', 'Alice Admin']);

        // Status: asc (active first) -> desc (protected Super Admin first)
        Livewire::test(Users::class)
            ->call('sortByColumn', 'status')
            ->assertSet('sortBy', 'status')
            ->assertSet('sortDir', 'asc')
            ->assertSeeInOrder(['Alice Admin', 'Bob Creator', 'Charlie Root'])
            ->call('sortByColumn', 'status')
            ->assertSet('sortBy', 'status')
            ->assertSet('sortDir', 'desc')
            ->assertSeeInOrder(['Charlie Root', 'Alice Admin', 'Bob Creator']);

        // Created at: asc (oldest first) -> desc (newest first)
        Livewire::test(Users::class)
            ->call('sortByColumn', 'created_at')
            ->assertSet('sortBy', 'created_at')
            ->assertSet('sortDir', 'asc')
            ->assertSeeInOrder(['Alice Admin', 'Charlie Root', 'Bob Creator'])
            ->call('sortByColumn', 'created_at')
            ->assertSet('sortBy', 'created_at')
            ->assertSet('sortDir', 'desc')
            ->assertSeeInOrder(['Bob Creator', 'Charlie Root', 'Alice Admin']);

        // Invalid column is safely ignored
        Livewire::test(Users::class)
            ->call('sortByColumn', 'password; DROP TABLE users;--')
            ->assertSet('sortBy', '')
            ->assertSet('sortDir', '');

        $this->assertDatabaseHas('users', ['id' => $superAdmin->id]);
    }

    public function test_livewire_persistent_middleware_blocks_requests_when_permission_is_revoked(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->creator()->create();
        $user->givePermissionTo(UserPermission::ViewUsers->value);
        $this->actingAs($user);

        $component = Livewire::test(Users::class);

        $user->revokePermissionTo(UserPermission::ViewUsers->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component->call('resetFilters')->assertForbidden();
    }

    public function test_user_service_enforces_super_admin_and_self_delete_guards_directly(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $service = app(UserContract::class);
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $creator = User::factory()->creator()->create();

        try {
            $service->create($admin, [
                'name' => 'Illegal Root',
                'email' => 'illegal@example.com',
                'password' => 'Secret123',
                'role' => UserRole::SuperAdmin->value,
            ]);
            $this->fail('Expected creating Super Admin via UserServices to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Super Admin', $exception->getMessage());
        }

        try {
            $service->update($admin, $superAdmin, [
                'name' => 'Hacked',
                'email' => $superAdmin->email,
                'role' => UserRole::Admin->value,
            ]);
            $this->fail('Expected updating Super Admin via UserServices to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Super Admin', $exception->getMessage());
        }

        try {
            $service->update($admin, $creator, [
                'name' => $creator->name,
                'email' => $creator->email,
                'role' => UserRole::SuperAdmin->value,
            ]);
            $this->fail('Expected promoting user to Super Admin via UserServices to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Super Admin', $exception->getMessage());
        }

        try {
            $service->delete($admin, $superAdmin);
            $this->fail('Expected deleting Super Admin via UserServices to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Super Admin', $exception->getMessage());
        }

        try {
            $service->delete($admin, $admin);
            $this->fail('Expected self-deletion via UserServices to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('sendiri', $exception->getMessage());
        }
    }
}
