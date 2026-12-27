<?php

namespace Database\Seeders;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Seed the default Spatie roles and permissions for the news/article portal.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (UserPermission::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        // Ensure newly created permissions are visible even if model events are disabled.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $rolePermissions = [
            UserRole::SuperAdmin->value => UserPermission::values(),
            UserRole::Admin->value => [
                UserPermission::ViewArticles->value,
                UserPermission::ViewAllArticles->value,
                UserPermission::CreateArticles->value,
                UserPermission::EditArticles->value,
                UserPermission::DeleteArticles->value,
                UserPermission::RequestPublishArticles->value,
                UserPermission::RequestEditArticles->value,
                UserPermission::RequestUnpublishArticles->value,
                UserPermission::RequestDeleteArticles->value,
                UserPermission::PublishArticles->value,
                UserPermission::ViewCategories->value,
                UserPermission::CreateCategories->value,
                UserPermission::EditCategories->value,
                UserPermission::DeleteCategories->value,
                UserPermission::ViewUsers->value,
                UserPermission::CreateUsers->value,
                UserPermission::EditUsers->value,
                UserPermission::DeleteUsers->value,
                UserPermission::ManageUsers->value,
                UserPermission::ViewSettings->value,
                UserPermission::EditSettings->value,
                UserPermission::ViewAds->value,
                UserPermission::CreateAds->value,
                UserPermission::EditAds->value,
                UserPermission::DeleteAds->value,
            ],
            UserRole::Editor->value => [
                UserPermission::ViewArticles->value,
                UserPermission::ViewAllArticles->value,
                UserPermission::EditArticles->value,
                UserPermission::RequestPublishArticles->value,
                UserPermission::ViewCategories->value,
            ],
            UserRole::Creator->value => [
                UserPermission::ViewArticles->value,
                UserPermission::CreateArticles->value,
                UserPermission::EditArticles->value,
                UserPermission::DeleteArticles->value,
                UserPermission::RequestPublishArticles->value,
                UserPermission::RequestEditArticles->value,
                UserPermission::RequestUnpublishArticles->value,
                UserPermission::RequestDeleteArticles->value,
                UserPermission::ViewCategories->value,
            ],
        ];

        foreach ($rolePermissions as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($permissions);
        }
    }
}
