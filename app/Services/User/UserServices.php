<?php

namespace App\Services\User;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UserServices implements UserContract
{
    public function __construct(
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = User::query()->with('roles');

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';

            $query->where(function (Builder $subQuery) use ($pattern): void {
                $subQuery
                    ->where('name', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern);
            });
        }

        $role = Str::lower(trim((string) ($filters['role'] ?? '')));

        if ($role !== '') {
            $query->whereHas('roles', function (Builder $roleQuery) use ($role): void {
                $roleQuery
                    ->where('guard_name', 'web')
                    ->where('name', $role);
            });
        }

        $this->applySorting(
            $query,
            (string) ($filters['sort_by'] ?? ''),
            (string) ($filters['sort_dir'] ?? ''),
        );

        return $query->paginate($perPage);
    }

    /**
     * {@inheritDoc}
     */
    public function getOverviewStats(): array
    {
        $totalCount = User::query()->count();
        $protectedCount = User::query()
            ->whereHas('roles', function (Builder $query): void {
                $query
                    ->where('guard_name', 'web')
                    ->where('name', UserRole::SuperAdmin->value);
            })
            ->count();

        return [
            'total_count' => $totalCount,
            'manageable_count' => max(0, $totalCount - $protectedCount),
            'protected_count' => $protectedCount,
            'roles_count' => Role::query()->where('guard_name', 'web')->count(),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function listFilterRoles(): Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function listAssignableRoles(): Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->where('name', '!=', UserRole::SuperAdmin->value)
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?User
    {
        return User::query()->with('roles')->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function create(User $actor, array $data): User
    {
        $role = $this->resolveAssignableRole($data['role']);
        $email = $this->normalizeEmail($data['email']);

        $user = DB::transaction(function () use ($data, $email, $role): User {
            $user = User::query()->create([
                'name' => trim($data['name']),
                'email' => $email,
                'password' => $data['password'],
            ]);

            $user->syncRoles([$role]);

            return $user;
        });

        $this->permissionRegistrar->forgetCachedPermissions();

        $created = $user->refresh()->load('roles');

        $this->recordRoleChange($actor, $created, null, $role->name);

        return $created;
    }

    /**
     * {@inheritDoc}
     */
    public function update(User $actor, User $target, array $data): User
    {
        $this->guardNotSuperAdmin($target, 'Akun Super Admin dilindungi dan tidak dapat diubah melalui menu ini.');

        $role = $this->resolveAssignableRole($data['role']);
        $oldRole = $target->getRoleNames()->first();
        $email = $this->normalizeEmail($data['email']);
        $password = isset($data['password']) && is_string($data['password']) && $data['password'] !== ''
            ? $data['password']
            : null;

        DB::transaction(function () use ($actor, $target, $data, $email, $role, $password): void {
            $target->fill([
                'name' => trim($data['name']),
                'email' => $email,
            ]);

            if ($target->isDirty('email')) {
                $target->email_verified_at = null;
            }

            if ($password !== null) {
                $target->password = $password;
                $target->setRememberToken(Str::random(60));
            }

            $target->save();
            $target->syncRoles([$role]);

            if ($password !== null && ! $actor->is($target)) {
                $this->revokeTokensAndSessions($target);
            }
        });

        $this->permissionRegistrar->forgetCachedPermissions();

        $updated = $target->refresh()->load('roles');

        if ($oldRole !== $role->name) {
            $this->recordRoleChange($actor, $updated, $oldRole, $role->name);
        }

        if ($password !== null) {
            activity('users')
                ->event('password_updated')
                ->performedOn($updated)
                ->causedBy($actor)
                ->log("Reset password for user ':subject.name'.");
        }

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(User $actor, User $target): void
    {
        $this->guardNotSuperAdmin($target, 'Akun Super Admin dilindungi dan tidak dapat dihapus.');

        if ($actor->is($target)) {
            throw new InvalidArgumentException('Anda tidak dapat menghapus akun Anda sendiri.');
        }

        DB::transaction(function () use ($target): void {
            $this->revokeTokensAndSessions($target);
            $target->syncRoles([]);
            $target->syncPermissions([]);
            $target->delete();
        });

        $this->permissionRegistrar->forgetCachedPermissions();
    }

    /**
     * Apply whitelisted column sorting or fall back to the default newest-first order.
     *
     * @param  Builder<User>  $query
     */
    private function applySorting(Builder $query, string $sortBy, string $sortDir): void
    {
        $direction = Str::lower(trim($sortDir));

        if (! in_array($direction, ['asc', 'desc'], true)) {
            $query->orderByDesc('users.created_at')->orderByDesc('users.id');

            return;
        }

        match (Str::lower(trim($sortBy))) {
            'name' => $query->orderBy('users.name', $direction)->orderBy('users.id', $direction),
            'role' => $query
                ->orderBy(
                    DB::table('model_has_roles')
                        ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                        ->select('roles.name')
                        ->whereColumn('model_has_roles.model_id', 'users.id')
                        ->where('model_has_roles.model_type', (new User)->getMorphClass())
                        ->where('roles.guard_name', 'web')
                        ->orderBy('roles.name')
                        ->limit(1),
                    $direction,
                )
                ->orderBy('users.name'),
            'status' => $query
                ->withExists([
                    'roles as is_protected' => function (Builder $roleQuery): void {
                        $roleQuery
                            ->where('guard_name', 'web')
                            ->where('name', UserRole::SuperAdmin->value);
                    },
                ])
                ->orderBy('is_protected', $direction)
                ->orderBy('users.name'),
            'created_at' => $query->orderBy('users.created_at', $direction)->orderBy('users.id', $direction),
            default => $query->orderByDesc('users.created_at')->orderByDesc('users.id'),
        };
    }

    /**
     * Ensure the target user does not hold the protected Super Admin role.
     */
    private function guardNotSuperAdmin(User $target, string $message): void
    {
        if ($target->isSuperAdmin()) {
            throw new InvalidArgumentException($message);
        }
    }

    /**
     * Resolve a role name on the web guard and reject the protected Super Admin role.
     */
    private function resolveAssignableRole(string $roleName): Role
    {
        $normalized = Str::lower(trim($roleName));

        if ($normalized === UserRole::SuperAdmin->value) {
            throw new InvalidArgumentException('Role Super Admin tidak dapat ditetapkan melalui menu ini.');
        }

        return Role::findByName($normalized, 'web');
    }

    /**
     * Normalize email addresses consistently.
     */
    private function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    /**
     * Revoke Sanctum tokens and database sessions for the given user.
     */
    private function revokeTokensAndSessions(User $user): void
    {
        $user->tokens()->delete();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->delete();
        }
    }

    /**
     * Log role assignment or change in English via Spatie Activitylog.
     */
    private function recordRoleChange(User $actor, User $target, ?string $oldRole, string $newRole): void
    {
        $changes = ['attributes' => ['role' => $newRole]];

        if ($oldRole !== null) {
            $changes['old'] = ['role' => $oldRole];
        }

        activity('users')
            ->event('access_updated')
            ->performedOn($target)
            ->causedBy($actor)
            ->withChanges($changes)
            ->log("Updated access control for user ':subject.name'.");
    }
}
