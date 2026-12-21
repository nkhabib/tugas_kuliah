<?php

namespace Tests\Feature;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_permission_seeder_assigns_expected_spatie_permissions(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->creator()->create();

        $this->assertTrue($superAdmin->can(UserPermission::PublishArticles->value));
        $this->assertTrue($superAdmin->can(UserPermission::ViewActivityLogs->value));
        $this->assertTrue($admin->can(UserPermission::PublishArticles->value));
        $this->assertFalse($admin->can(UserPermission::ViewActivityLogs->value));
        $this->assertTrue($creator->can(UserPermission::CreateArticles->value));
        $this->assertTrue($creator->can(UserPermission::DeleteArticles->value));
        $this->assertFalse($creator->can(UserPermission::PublishArticles->value));
        $this->assertFalse($creator->can(UserPermission::ViewActivityLogs->value));
    }

    public function test_database_seeder_seeds_roles_permissions_and_default_users(): void
    {
        $this->seed(DatabaseSeeder::class);

        $superAdmin = User::query()->where('email', 'wpamin5@gmail.com')->firstOrFail();
        $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
        $creator = User::query()->where('email', 'creator@example.com')->firstOrFail();

        $this->assertTrue($superAdmin->hasRole(UserRole::SuperAdmin));
        $this->assertTrue($admin->hasRole(UserRole::Admin));
        $this->assertTrue($creator->hasRole(UserRole::Creator));
        $this->assertTrue($admin->can(UserPermission::PublishArticles->value));
    }
}
