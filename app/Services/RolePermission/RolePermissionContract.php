<?php

namespace App\Services\RolePermission;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

#[Bind(RolePermissionServices::class)]
interface RolePermissionContract
{
    /**
     * Get summary metrics for roles, permissions, and users.
     *
     * @return array{roles_count: int, permissions_count: int, users_count: int}
     */
    public function getOverviewStats(): array;

    /**
     * List all web-guard roles with permissions and user counts.
     *
     * @return Collection<int, Role>
     */
    public function listRoles(): Collection;

    /**
     * List all web-guard permissions ordered by name.
     *
     * @return Collection<int, Permission>
     */
    public function listPermissions(): Collection;

    /**
     * List users with their assigned roles and direct permissions.
     *
     * @return Collection<int, User>
     */
    public function listUsers(string $search = ''): Collection;

    /**
     * Create a new web-guard role and optionally attach permissions.
     *
     * @param  list<string>  $permissions
     */
    public function createRole(string $name, array $permissions = []): Role;

    /**
     * Synchronize permissions assigned to a role.
     *
     * @param  list<string>  $permissions
     */
    public function syncRolePermissions(Role $role, array $permissions): Role;

    /**
     * Delete a non-core role when no users are assigned to it.
     */
    public function deleteRole(Role $role): void;

    /**
     * Create a new web-guard permission.
     */
    public function createPermission(string $name): Permission;

    /**
     * Delete a non-core permission.
     */
    public function deletePermission(Permission $permission): void;

    /**
     * Synchronize a user's primary role and direct permissions.
     *
     * @param  list<string>  $directPermissions
     */
    public function updateUserAccess(User $actor, User $target, string $roleName, array $directPermissions = []): User;
}
