<?php

namespace App\Services\User;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Role;

#[Bind(UserServices::class)]
interface UserContract
{
    /**
     * Paginate users with optional search, role, and column sort filters.
     *
     * @param  array{
     *     search?: string,
     *     role?: string,
     *     sort_by?: string,
     *     sort_dir?: string,
     * }  $filters
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get summary metrics for the user management overview cards.
     *
     * @return array{total_count: int, manageable_count: int, protected_count: int, roles_count: int}
     */
    public function getOverviewStats(): array;

    /**
     * List all web-guard roles available for filtering.
     *
     * @return Collection<int, Role>
     */
    public function listFilterRoles(): Collection;

    /**
     * List all web-guard roles that may be assigned via user management (excluding Super Admin).
     *
     * @return Collection<int, Role>
     */
    public function listAssignableRoles(): Collection;

    /**
     * Find a user by ID along with assigned roles.
     */
    public function findById(int $id): ?User;

    /**
     * Create a new non-Super Admin user and assign their role.
     *
     * @param  array{name: string, email: string, password: string, role: string}  $data
     */
    public function create(User $actor, array $data): User;

    /**
     * Update an existing non-Super Admin user and optionally rotate their password.
     *
     * @param  array{name: string, email: string, role: string, password?: string|null}  $data
     */
    public function update(User $actor, User $target, array $data): User;

    /**
     * Permanently delete a non-Super Admin user (and not the acting user) after revoking sessions and tokens.
     */
    public function delete(User $actor, User $target): void;
}
