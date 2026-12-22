<?php

namespace Tests\Feature;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Admin\RolePermissions;
use App\Models\User;
use App\Services\RolePermission\RolePermissionContract;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePermissionManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_super_admin_can_access_roles_permissions_page(): void
    {
        $this->get(route('admin.roles.index'))
            ->assertRedirect(route('admin.login'));

        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('admin.roles.index'))
            ->assertForbidden();

        $creator = User::factory()->creator()->create();
        $this->actingAs($creator)
            ->get(route('admin.roles.index'))
            ->assertForbidden();

        $superAdmin = User::factory()->superAdmin()->create();
        $response = $this->actingAs($superAdmin)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Total Role')
            ->assertSee('Total Izin')
            ->assertSee('Daftar Role');

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());
    }

    public function test_users_with_roles_manage_permission_via_role_or_direct_permission_can_access_roles_permissions_page(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $customRole = Role::create(['name' => 'security_editor', 'guard_name' => 'web']);
        $customRole->givePermissionTo(UserPermission::ManageRoles->value);

        $roleGrantedUser = User::factory()->create();
        $roleGrantedUser->assignRole($customRole);

        $this->actingAs($roleGrantedUser)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Role & Izin');

        $directGrantedUser = User::factory()->creator()->create();
        $directGrantedUser->givePermissionTo(UserPermission::ManageRoles->value);

        $this->actingAs($directGrantedUser)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Role & Izin');
    }

    public function test_super_admin_can_create_sync_and_delete_custom_role_but_not_core_roles(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin);

        Livewire::test(RolePermissions::class)
            ->set('newRoleName', 'Editor_Berita')
            ->call('createRole')
            ->assertHasNoErrors()
            ->assertSee("Role 'editor_berita' berhasil ditambahkan.")
            ->assertDispatched('swal-notify', icon: 'success', title: 'Berhasil', text: "Role 'editor_berita' berhasil ditambahkan.")
            ->set('rolePermissions', [
                UserPermission::ViewArticles->value,
                UserPermission::PublishArticles->value,
            ])
            ->call('saveRolePermissions')
            ->assertHasNoErrors()
            ->assertSee("Izin akses untuk role 'editor_berita' berhasil diperbarui.")
            ->assertDispatched('swal-notify', icon: 'success', title: 'Berhasil', text: "Izin akses untuk role 'editor_berita' berhasil diperbarui.");

        $customRole = Role::findByName('editor_berita', 'web');
        $this->assertTrue($customRole->hasPermissionTo(UserPermission::PublishArticles->value));
        $this->assertFalse($customRole->hasPermissionTo(UserPermission::DeleteArticles->value));

        Livewire::test(RolePermissions::class)
            ->assertSee('aria-label="Hapus role"', false);

        $coreRole = Role::findByName(UserRole::Admin->value, 'web');

        Livewire::test(RolePermissions::class)
            ->call('deleteRole', $coreRole->id)
            ->assertSee('Role bawaan sistem tidak dapat dihapus.');

        Livewire::test(RolePermissions::class)
            ->call('deleteRole', $customRole->id)
            ->assertSee("Role 'editor_berita' berhasil dihapus.");

        $this->assertDatabaseMissing('roles', ['name' => 'editor_berita', 'guard_name' => 'web']);
    }

    public function test_permissions_card_is_read_only_list_and_does_not_render_add_permission_form(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Daftar Izin (Permissions)')
            ->assertSee(UserPermission::ViewArticles->value)
            ->assertDontSee('Tambah Izin Baru');
    }

    public function test_role_permission_service_can_create_and_delete_custom_permission_while_protecting_core_permissions(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $service = app(RolePermissionContract::class);

        $customPermission = $service->createPermission('Categories.Manage');
        $this->assertSame('categories.manage', $customPermission->name);

        $corePermission = Permission::findByName(UserPermission::ViewArticles->value, 'web');

        try {
            $service->deletePermission($corePermission);
            $this->fail('Expected core permission deletion to throw InvalidArgumentException.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('Izin bawaan artikel tidak dapat dihapus.', $exception->getMessage());
        }

        $service->deletePermission($customPermission);
        $this->assertDatabaseMissing('permissions', ['name' => 'categories.manage', 'guard_name' => 'web']);
    }

    public function test_super_admin_can_update_other_user_access_but_cannot_demote_self(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Root Owner']);
        $creator = User::factory()->creator()->create(['name' => 'Writer Satu']);

        $this->actingAs($superAdmin);

        Livewire::test(RolePermissions::class)
            ->call('switchTab', 'users')
            ->call('selectUser', $creator->id)
            ->set('selectedUserRole', UserRole::Admin->value)
            ->set('userDirectPermissions', [UserPermission::PublishArticles->value])
            ->call('saveUserAccess')
            ->assertHasNoErrors()
            ->assertSee("Hak akses untuk 'Writer Satu' berhasil diperbarui.");

        $freshCreator = $creator->fresh();
        $this->assertTrue($freshCreator->hasRole(UserRole::Admin->value));
        $this->assertTrue($freshCreator->hasDirectPermission(UserPermission::PublishArticles->value));

        Livewire::test(RolePermissions::class)
            ->call('switchTab', 'users')
            ->call('selectUser', $superAdmin->id)
            ->set('selectedUserRole', UserRole::Creator->value)
            ->call('saveUserAccess')
            ->assertSee('Anda tidak dapat menurunkan role Super Admin akun sendiri.');

        $this->assertTrue($superAdmin->fresh()->hasRole(UserRole::SuperAdmin->value));
    }

    public function test_deleting_role_assigned_to_users_is_rejected(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $superAdmin = User::factory()->superAdmin()->create();
        $role = Role::create(['name' => 'reviewer', 'guard_name' => 'web']);
        $reviewer = User::factory()->create();
        $reviewer->assignRole($role);

        $this->actingAs($superAdmin);

        Livewire::test(RolePermissions::class)
            ->call('deleteRole', $role->id)
            ->assertSee('Role masih digunakan oleh user.');

        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_super_admin_can_bulk_select_and_clear_role_and_user_permissions(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $superAdmin = User::factory()->superAdmin()->create();
        $creator = User::factory()->creator()->create();
        $allPermissions = UserPermission::values();
        sort($allPermissions);

        $this->actingAs($superAdmin);

        $creatorRole = Role::findByName(UserRole::Creator->value, 'web');

        $roleComponent = Livewire::test(RolePermissions::class)
            ->call('selectRole', $creatorRole->id)
            ->call('selectAllRolePermissions');

        $selectedRolePerms = $roleComponent->get('rolePermissions');
        sort($selectedRolePerms);
        $this->assertSame($allPermissions, $selectedRolePerms);

        $roleComponent
            ->call('clearRolePermissions')
            ->assertSet('rolePermissions', []);

        $userComponent = Livewire::test(RolePermissions::class)
            ->call('switchTab', 'users')
            ->call('selectUser', $creator->id)
            ->call('selectAllUserPermissions');

        $selectedUserPerms = $userComponent->get('userDirectPermissions');
        sort($selectedUserPerms);
        $this->assertSame($allPermissions, $selectedUserPerms);

        $userComponent
            ->call('clearUserPermissions')
            ->assertSet('userDirectPermissions', []);
    }
}
