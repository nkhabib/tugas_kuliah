<?php

namespace App\Services\Home;

use App\Models\Article;
use App\Models\Category;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

#[Bind(HomeServices::class)]
interface HomeContract
{
    /**
     * Gather published portal data needed to render the public homepage.
     *
     * @param  array{
     *     q?: string|null,
     *     kategori?: string|null,
     * }  $filters
     * @return array{
     *     categories: Collection<int, Category>,
     *     activeCategory: Category|null,
     *     search: string,
     *     headline: Article|null,
     *     articles: LengthAwarePaginator<int, Article>,
     *     sideArticles: Collection<int, Article>,
     *     totalPublishedCount: int,
     *     seo: array<string, mixed>,
     * }
     */
    public function getHomepageData(array $filters = [], int $perPage = 8): array;

    /**
     * Gather published article detail data, related articles, sidebar recommendations, and SEO metadata.
     *
     * @return array{
     *     article: Article,
     *     categories: Collection<int, Category>,
     *     activeCategory: Category|null,
     *     search: string,
     *     renderedHtml: string,
     *     wordCount: int,
     *     relatedArticles: Collection<int, Article>,
     *     sideArticles: Collection<int, Article>,
     *     seo: array<string, mixed>,
     * }|null
     */
    public function getArticleDetailData(string $slug): ?array;
}
