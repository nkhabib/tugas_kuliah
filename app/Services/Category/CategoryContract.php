<?php

namespace App\Services\Category;

use App\Models\Category;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

#[Bind(CategoryServices::class)]
interface CategoryContract
{
    /**
     * Paginate categories with optional search, status, and column sort filters.
     *
     * @param  array{
     *     search?: string,
     *     status?: string,
     *     sort_by?: string,
     *     sort_dir?: string,
     * }  $filters
     * @return LengthAwarePaginator<int, Category>
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get summary metrics for the category management overview cards.
     *
     * @return array{total_count: int, active_count: int, inactive_count: int, recent_count: int}
     */
    public function getOverviewStats(): array;

    /**
     * Find a category by ID.
     */
    public function findById(int $id): ?Category;

    /**
     * Create a new article category.
     *
     * @param  array{name: string, slug?: string|null, description?: string|null, is_active?: bool}  $data
     */
    public function create(array $data): Category;

    /**
     * Update an existing article category.
     *
     * @param  array{name: string, slug?: string|null, description?: string|null, is_active?: bool}  $data
     */
    public function update(Category $category, array $data): Category;

    /**
     * Toggle the active status of a category.
     */
    public function toggleStatus(Category $category): Category;

    /**
     * Permanently delete an article category.
     */
    public function delete(Category $category): void;
}
