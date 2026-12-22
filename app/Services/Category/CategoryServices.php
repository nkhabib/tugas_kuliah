<?php

namespace App\Services\Category;

use App\Models\Category;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CategoryServices implements CategoryContract
{
    /**
     * {@inheritDoc}
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Category::query();

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';

            $query->where(function (Builder $subQuery) use ($pattern): void {
                $subQuery
                    ->where('name', 'like', $pattern)
                    ->orWhere('slug', 'like', $pattern)
                    ->orWhere('description', 'like', $pattern);
            });
        }

        $status = Str::lower(trim((string) ($filters['status'] ?? '')));

        match ($status) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            default => null,
        };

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
        $totalCount = Category::query()->count();
        $activeCount = Category::query()->where('is_active', true)->count();

        return [
            'total_count' => $totalCount,
            'active_count' => $activeCount,
            'inactive_count' => max(0, $totalCount - $activeCount),
            'recent_count' => Category::query()
                ->where('created_at', '>=', now()->subDays(30))
                ->count(),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?Category
    {
        return Category::query()->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): Category
    {
        $attributes = $this->normalizeAttributes($data);
        $this->ensureUnique($attributes['name'], $attributes['slug']);

        return DB::transaction(fn (): Category => Category::query()->create($attributes)->refresh());
    }

    /**
     * {@inheritDoc}
     */
    public function update(Category $category, array $data): Category
    {
        $attributes = $this->normalizeAttributes($data);
        $this->ensureUnique($attributes['name'], $attributes['slug'], $category->id);

        return DB::transaction(function () use ($category, $attributes): Category {
            $category->fill($attributes);
            $category->save();

            return $category->refresh();
        });
    }

    /**
     * {@inheritDoc}
     */
    public function toggleStatus(Category $category): Category
    {
        return DB::transaction(function () use ($category): Category {
            $category->is_active = ! $category->is_active;
            $category->save();

            return $category->refresh();
        });
    }

    /**
     * {@inheritDoc}
     */
    public function delete(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            $category->delete();
        });
    }

    /**
     * Apply whitelisted column sorting or fall back to the default newest-first order.
     *
     * @param  Builder<Category>  $query
     */
    private function applySorting(Builder $query, string $sortBy, string $sortDir): void
    {
        $direction = Str::lower(trim($sortDir));

        if (! in_array($direction, ['asc', 'desc'], true)) {
            $query->orderByDesc('categories.created_at')->orderByDesc('categories.id');

            return;
        }

        match (Str::lower(trim($sortBy))) {
            'name' => $query->orderBy('categories.name', $direction)->orderBy('categories.id', $direction),
            'slug' => $query->orderBy('categories.slug', $direction)->orderBy('categories.id', $direction),
            'is_active' => $query->orderBy('categories.is_active', $direction)->orderBy('categories.name'),
            'created_at' => $query->orderBy('categories.created_at', $direction)->orderBy('categories.id', $direction),
            default => $query->orderByDesc('categories.created_at')->orderByDesc('categories.id'),
        };
    }

    /**
     * Normalize category attributes and enforce basic non-empty invariants.
     *
     * @param  array{name: string, slug?: string|null, description?: string|null, is_active?: bool}  $data
     * @return array{name: string, slug: string, description: ?string, is_active: bool}
     */
    private function normalizeAttributes(array $data): array
    {
        $name = trim($data['name']);

        if ($name === '') {
            throw new InvalidArgumentException('Nama kategori wajib diisi.');
        }

        $rawSlug = trim((string) ($data['slug'] ?? ''));
        $slug = Str::slug($rawSlug !== '' ? $rawSlug : $name);

        if ($slug === '') {
            throw new InvalidArgumentException('Slug kategori tidak valid.');
        }

        $description = trim((string) ($data['description'] ?? ''));

        return [
            'name' => $name,
            'slug' => $slug,
            'description' => $description !== '' ? $description : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    /**
     * Ensure category name and slug remain unique across records.
     */
    private function ensureUnique(string $name, string $slug, ?int $ignoreId = null): void
    {
        $nameExists = Category::query()
            ->where('name', $name)
            ->when($ignoreId !== null, fn (Builder $query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($nameExists) {
            throw new InvalidArgumentException('Nama kategori sudah digunakan.');
        }

        $slugExists = Category::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn (Builder $query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($slugExists) {
            throw new InvalidArgumentException('Slug kategori sudah digunakan.');
        }
    }
}
