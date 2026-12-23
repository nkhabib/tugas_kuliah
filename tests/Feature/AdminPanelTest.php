<?php

namespace Tests\Feature;

use App\Enums\UserPermission;
use App\Livewire\Admin\Profile;
use App\Livewire\Admin\RolePermissions;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_sidebar_theme_toggle_and_role_navigation(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $superAdmin = User::factory()->superAdmin()->create();
        $response = $this->actingAs($superAdmin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('Portal Editorial')
            ->assertSee('Berita & Artikel')
            ->assertSee('Manajemen User')
            ->assertSee('Role & Izin')
            ->assertSee('Profil Saya')
            ->assertSee('Ubah ke mode gelap')
            ->assertSee('livewire:navigated', false);

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());

        $creator = User::factory()->creator()->create();
        $this->actingAs($creator)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Berita & Artikel')
            ->assertDontSee('Manajemen User')
            ->assertDontSee('Role & Izin');
    }

    public function test_profile_page_requires_authentication_and_renders_without_laravel_branding(): void
    {
        $this->get(route('admin.profile'))
            ->assertRedirect(route('admin.login'));

        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.profile'));

        $response->assertOk()
            ->assertSee('Informasi Profil')
            ->assertSee('Ubah Password')
            ->assertSee($admin->email);

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());
    }

    public function test_user_can_update_profile_information(): void
    {
        $user = User::factory()->admin()->create([
            'name' => 'Old Name',
            'email' => 'old@example.com',
        ]);

        $this->actingAs($user);

        Livewire::test(Profile::class)
            ->set('name', 'New Admin Name')
            ->set('email', 'NEW@example.com')
            ->call('updateProfile')
            ->assertHasNoErrors()
            ->assertSee('Profil berhasil diperbarui.');

        $fresh = $user->fresh();
        $this->assertSame('New Admin Name', $fresh->name);
        $this->assertSame('new@example.com', $fresh->email);
        $this->assertNull($fresh->email_verified_at);
    }

    public function test_user_can_update_password_with_valid_current_password(): void
    {
        $user = User::factory()->creator()->create([
            'password' => 'old-password',
        ]);

        $this->actingAs($user);

        Livewire::test(Profile::class)
            ->set('current_password', 'wrong-password')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('updatePassword')
            ->assertHasErrors(['current_password']);

        Livewire::test(Profile::class)
            ->set('current_password', 'old-password')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('updatePassword')
            ->assertHasNoErrors()
            ->assertSee('Password berhasil diperbarui.');

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_post_logout_route_logs_out_authenticated_admin_user(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->post(route('admin.logout'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest();
    }

    public function test_every_admin_route_enforces_access_control_middleware_and_allows_custom_spatie_roles(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $noRoleUser = User::factory()->create();

        $this->actingAs($noRoleUser)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($noRoleUser)->get(route('admin.profile'))->assertForbidden();
        $this->actingAs($noRoleUser)->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($noRoleUser)->post(route('admin.logout'))->assertForbidden();

        $customRole = Role::create(['name' => 'reviewer', 'guard_name' => 'web']);
        $editor = User::factory()->create();
        $editor->assignRole($customRole);

        $this->actingAs($editor)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($editor)->get(route('admin.profile'))->assertOk();
        $this->actingAs($editor)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($editor)->get(route('admin.roles.index'))->assertForbidden();

        $editor->givePermissionTo(UserPermission::ViewUsers->value);
        $this->actingAs($editor)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Manajemen User')
            ->assertDontSee('Role & Izin');

        $this->actingAs($editor)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Daftar User');
    }

    public function test_livewire_persistent_middleware_blocks_requests_when_role_is_revoked(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin);

        $component = Livewire::test(RolePermissions::class);

        $superAdmin->syncRoles([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component->call('switchTab', 'users')->assertForbidden();
    }
}
