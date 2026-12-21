<?php

namespace App\Services\RolePermission;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionServices implements RolePermissionContract
{
    public function __construct(
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function getOverviewStats(): array
    {
        return [
            'roles_count' => Role::query()->where('guard_name', 'web')->count(),
            'permissions_count' => Permission::query()->where('guard_name', 'web')->count(),
            'users_count' => User::query()->count(),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function listRoles(): Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->with('permissions')
            ->withCount('users')
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function listPermissions(): Collection
    {
        return Permission::query()
            ->where('guard_name', 'web')
            ->withCount('roles')
            ->orderBy('name')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function listUsers(string $search = ''): Collection
    {
        $term = trim($search);

        return User::query()
            ->with(['roles', 'permissions'])
            ->when($term !== '', function ($query) use ($term): void {
                $escaped = addcslashes($term, '%_\\');
                $query->where(function ($subQuery) use ($escaped): void {
                    $subQuery
                        ->where('name', 'like', '%'.$escaped.'%')
                        ->orWhere('email', 'like', '%'.$escaped.'%');
                });
            })
            ->orderBy('name')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function createRole(string $name, array $permissions = []): Role
    {
        $normalizedName = Str::lower(trim($name));

        $role = DB::transaction(function () use ($normalizedName, $permissions): Role {
            $role = Role::create([
                'name' => $normalizedName,
                'guard_name' => 'web',
            ]);

            if ($permissions !== []) {
                $role->syncPermissions($this->resolveWebPermissions($permissions));
            }

            return $role;
        });

        $this->permissionRegistrar->forgetCachedPermissions();

        return $role->load('permissions')->loadCount('users');
    }

    /**
     * {@inheritDoc}
     */
    public function syncRolePermissions(Role $role, array $permissions): Role
    {
        DB::transaction(function () use ($role, $permissions): void {
            $role->syncPermissions($this->resolveWebPermissions($permissions));
        });

        $this->permissionRegistrar->forgetCachedPermissions();

        return $role->refresh()->load('permissions')->loadCount('users');
    }

    /**
     * {@inheritDoc}
     */
    public function deleteRole(Role $role): void
    {
        if (in_array($role->name, UserRole::values(), true)) {
            throw new InvalidArgumentException('Role bawaan sistem tidak dapat dihapus.');
        }

        if ($role->users()->exists()) {
            throw new InvalidArgumentException('Role masih digunakan oleh user. Pindahkan role user terlebih dahulu.');
        }

        DB::transaction(function () use ($role): void {
            $role->syncPermissions([]);
            $role->delete();
        });

        $this->permissionRegistrar->forgetCachedPermissions();
    }

    /**
     * {@inheritDoc}
     */
    public function createPermission(string $name): Permission
    {
        $normalizedName = Str::lower(trim($name));

        $permission = Permission::create([
            'name' => $normalizedName,
            'guard_name' => 'web',
        ]);

        $this->permissionRegistrar->forgetCachedPermissions();

        return $permission;
    }

    /**
     * {@inheritDoc}
     */
    public function deletePermission(Permission $permission): void
    {
        if (in_array($permission->name, UserPermission::values(), true)) {
            throw new InvalidArgumentException('Izin bawaan artikel tidak dapat dihapus.');
        }

        DB::transaction(function () use ($permission): void {
            $permission->roles()->detach();
            $permission->users()->detach();
            $permission->delete();
        });

        $this->permissionRegistrar->forgetCachedPermissions();
    }

    /**
     * {@inheritDoc}
     */
    public function updateUserAccess(User $actor, User $target, string $roleName, array $directPermissions = []): User
    {
        $normalizedRole = Str::lower(trim($roleName));

        if ($actor->is($target) && $actor->hasRole(UserRole::SuperAdmin->value) && $normalizedRole !== UserRole::SuperAdmin->value) {
            throw new InvalidArgumentException('Anda tidak dapat menurunkan role Super Admin akun sendiri.');
        }

        $role = Role::findByName($normalizedRole, 'web');

        DB::transaction(function () use ($target, $role, $directPermissions): void {
            $target->syncRoles([$role]);
            $target->syncPermissions($this->resolveWebPermissions($directPermissions));
        });

        $this->permissionRegistrar->forgetCachedPermissions();

        return $target->refresh()->load(['roles', 'permissions']);
    }

    /**
     * Resolve permission names into web-guard Permission models.
     *
     * @param  list<string>  $permissions
     * @return Collection<int, Permission>
     */
    private function resolveWebPermissions(array $permissions): Collection
    {
        $normalized = array_values(array_unique(array_filter(array_map(
            static fn (string $permission): string => Str::lower(trim($permission)),
            $permissions,
        ))));

        if ($normalized === []) {
            return new Collection;
        }

        return Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $normalized)
            ->get();
    }
}
