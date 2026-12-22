<?php

namespace App\Services\Article;

use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;

#[Bind(ArticleServices::class)]
interface ArticleContract
{
    /**
     * Retrieve active categories ordered alphabetically for article assignment.
     *
     * @return Collection<int, Category>
     */
    public function getActiveCategories(): Collection;

    /**
     * Check whether a normalized slug is available across all articles (including soft-deleted records).
     */
    public function isSlugAvailable(string $slug): bool;

    /**
     * Validate and store an inline article content image on filesystem storage (never in the database).
     *
     * @return array{filename: string, url: string}
     */
    public function storeInlineImage(UploadedFile $image): array;

    /**
     * Safely resolve a stored inline article image from private filesystem storage.
     *
     * @return array{path: string, mime: string, last_modified: int, etag: string}|null
     */
    public function resolveInlineImage(string $filename): ?array;

    /**
     * Delete validated inline article image files from filesystem storage.
     *
     * @param  list<string>  $filenames
     */
    public function deleteInlineImages(array $filenames): void;

    /**
     * Create a new draft article with one or more active categories and an optional cover image.
     *
     * @param  array{
     *     title: string,
     *     slug?: string|null,
     *     excerpt?: string|null,
     *     content: string,
     *     category_ids: list<int|string>,
     *     featured_image_alt?: string|null,
     *     featured_image_caption?: string|null,
     *     is_featured?: bool,
     *     allow_comments?: bool,
     *     tags?: list<string>|string|null,
     *     meta_title?: string|null,
     *     meta_description?: string|null,
     * }  $data
     */
    public function create(User $author, array $data, ?UploadedFile $featuredImage = null): Article;
}
