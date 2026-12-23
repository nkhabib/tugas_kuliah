<?php

namespace App\Services\Home;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\Category;
use App\Services\SiteSetting\SiteSettingContract;
use App\Support\SeoMeta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class HomeServices implements HomeContract
{
    public const CATEGORY_TAB_LIMIT = 10;

    public const SIDE_ARTICLES_LIMIT = 5;

    public function __construct(
        private readonly SiteSettingContract $siteSettingService,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function getHomepageData(array $filters = [], int $perPage = 8): array
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->limit(self::CATEGORY_TAB_LIMIT)
            ->get(['id', 'name', 'slug', 'description']);

        $search = trim((string) ($filters['q'] ?? ''));
        $categorySlug = Str::lower(trim((string) ($filters['kategori'] ?? '')));

        $activeCategory = $categorySlug !== ''
            ? ($categories->firstWhere('slug', $categorySlug) ?? Category::query()
                ->where('is_active', true)
                ->where('slug', $categorySlug)
                ->first(['id', 'name', 'slug', 'description']))
            : null;

        $publishedBase = $this->publishedQuery();
        $totalPublishedCount = (clone $publishedBase)->count();

        $headline = null;

        if ($search === '') {
            $headlineQuery = (clone $publishedBase)
                ->with(['author:id,name', 'categories:id,name,slug']);

            if ($activeCategory instanceof Category) {
                $headlineQuery->whereHas('categories', function (Builder $categoryQuery) use ($activeCategory): void {
                    $categoryQuery->where('categories.id', $activeCategory->id);
                });
            }

            $headline = $headlineQuery
                ->orderByDesc('is_featured')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->first();
        }

        $articlesQuery = (clone $publishedBase)
            ->with(['author:id,name', 'categories:id,name,slug']);

        if ($headline instanceof Article) {
            $articlesQuery->where('articles.id', '!=', $headline->id);
        }

        if ($activeCategory instanceof Category) {
            $articlesQuery->whereHas('categories', function (Builder $categoryQuery) use ($activeCategory): void {
                $categoryQuery->where('categories.id', $activeCategory->id);
            });
        }

        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';

            $articlesQuery->where(function (Builder $subQuery) use ($pattern): void {
                $subQuery
                    ->where('title', 'like', $pattern)
                    ->orWhere('excerpt', 'like', $pattern)
                    ->orWhere('content', 'like', $pattern)
                    ->orWhereHas('author', function (Builder $authorQuery) use ($pattern): void {
                        $authorQuery->where('name', 'like', $pattern);
                    });
            });
        }

        $articles = $articlesQuery
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $sideArticles = $this->resolveSideArticles($publishedBase, $headline);
        $siteSettings = $this->siteSettingService->get();

        return [
            'categories' => $categories,
            'activeCategory' => $activeCategory,
            'search' => $search,
            'headline' => $headline,
            'articles' => $articles,
            'sideArticles' => $sideArticles,
            'totalPublishedCount' => $totalPublishedCount,
            'seo' => SeoMeta::forHomepage(
                siteSettings: $siteSettings,
                activeCategory: $activeCategory,
                search: $search,
                headline: $headline,
                articles: $articles,
            ),
        ];
    }

    /**
     * Build the base query for publicly visible published articles.
     *
     * @return Builder<Article>
     */
    private function publishedQuery(): Builder
    {
        return Article::query()
            ->where('status', ArticleStatus::Published->value)
            ->where(function (Builder $query): void {
                $query->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            });
    }

    /**
     * Fetch secondary articles for the right sidebar, avoiding duplication with the active headline.
     *
     * @param  Builder<Article>  $publishedBase
     * @return Collection<int, Article>
     */
    private function resolveSideArticles(Builder $publishedBase, ?Article $headline): Collection
    {
        return (clone $publishedBase)
            ->with(['categories:id,name,slug'])
            ->when($headline instanceof Article, static fn (Builder $query) => $query->where('articles.id', '!=', $headline->id))
            ->orderByDesc('views_count')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(self::SIDE_ARTICLES_LIMIT)
            ->get([
                'id',
                'title',
                'slug',
                'featured_image_path',
                'featured_image_alt',
                'reading_time_minutes',
                'published_at',
                'views_count',
            ]);
    }
}
