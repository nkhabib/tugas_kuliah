<?php

namespace App\Services\Article;

use App\Enums\ArticleRequestType;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;

#[Bind(ArticleServices::class)]
interface ArticleContract
{
    /**
     * Paginate articles visible to the given actor with whitelisted filters and sorting.
     *
     * @param  array{
     *     search?: string|null,
     *     status?: string|null,
     *     category_id?: int|string|null,
     *     author_id?: int|string|null,
     *     featured?: string|null,
     *     edit_request?: string|null,
     *     trash?: string|null,
     *     sort_by?: string|null,
     *     sort_dir?: string|null,
     * }  $filters
     * @return LengthAwarePaginator<int, Article>
     */
    public function paginateForActor(User $actor, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Compute article overview statistics scoped to what the given actor may view.
     *
     * @return array{
     *     total_count: int,
     *     draft_count: int,
     *     published_count: int,
     *     featured_count: int,
     *     trashed_count: int,
     *     pending_edit_requests_count: int,
     *     pending_requests_total: int,
     *     pending_publish_count: int,
     *     pending_edit_count: int,
     *     pending_unpublish_count: int,
     *     pending_delete_count: int,
     * }
     */
    public function getOverviewStatsForActor(User $actor): array;

    /**
     * Paginate all active articles currently waiting for admin review (publish, edit, unpublish, or delete).
     *
     * @param  array{
     *     search?: string|null,
     *     request_type?: string|null,
     *     sort_by?: string|null,
     *     sort_dir?: string|null,
     * }  $filters
     * @return LengthAwarePaginator<int, Article>
     */
    public function paginateReviewQueue(User $actor, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Compute pending review queue counts grouped by request type (zeroed for actors without articles.publish).
     *
     * @return array{total_count: int, publish_count: int, edit_count: int, unpublish_count: int, delete_count: int}
     */
    public function getReviewQueueStats(User $actor): array;

    /**
     * Count total pending review items for sidebar badge display (zero for actors without articles.publish).
     */
    public function countPendingReviewQueue(User $actor): int;

    /**
     * Retrieve authors available for the listing filter dropdown (empty for actors without articles.view_all).
     *
     * @return Collection<int, User>
     */
    public function listAuthorsForFilter(User $actor): Collection;

    /**
     * Find an article by ID including soft-deleted records and eager-loaded author/categories.
     */
    public function findByIdWithRelations(int $id): ?Article;

    /**
     * Retrieve active categories ordered alphabetically for article assignment.
     *
     * @return Collection<int, Category>
     */
    public function getActiveCategories(): Collection;

    /**
     * Check whether a normalized slug is available across all articles (including soft-deleted records).
     */
    public function isSlugAvailable(string $slug, ?int $ignoreId = null): bool;

    /**
     * Validate and store an inline article content image on filesystem storage (never in the database).
     *
     * @return array{filename: string, url: string}
     */
    public function storeInlineImage(UploadedFile $image): array;

    /**
     * Validate, sanitize via GD re-encoding, and store raw raster image bytes in private storage.
     *
     * @return array{filename: string, path: string}
     */
    public function storeImageBytes(string $rawBytes, string $directory, string $prefix): array;

    /**
     * Safely resolve a stored inline article image from private filesystem storage.
     *
     * @return array{path: string, mime: string, last_modified: int, etag: string}|null
     */
    public function resolveInlineImage(string $filename): ?array;

    /**
     * Safely resolve an article's featured cover image from private filesystem storage.
     *
     * @return array{path: string, mime: string, last_modified: int, etag: string}|null
     */
    public function resolveCoverImage(Article $article): ?array;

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

    /**
     * Update an existing article, synchronizing categories, tags, and cover image safely.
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
    public function update(User $actor, Article $article, array $data, ?UploadedFile $featuredImage = null, bool $removeCoverImage = false): Article;

    /**
     * Publish an article immediately.
     */
    public function publish(User $actor, Article $article): Article;

    /**
     * Revert a published article back to draft status.
     */
    public function unpublish(User $actor, Article $article): Article;

    /**
     * Submit a draft article for admin publish review.
     */
    public function requestPublish(User $actor, Article $article): Article;

    /**
     * Cancel a pending publication request and revert the article back to draft.
     */
    public function cancelRequestPublish(User $actor, Article $article): Article;

    /**
     * Reject a pending publication request as admin and return the article back to draft.
     */
    public function rejectPublishRequest(User $actor, Article $article, ?string $rejectionReason = null): Article;

    /**
     * Submit a request (edit, unpublish, or delete) to admin for a published article owned by a creator.
     */
    public function requestEdit(User $actor, Article $article, ?string $reason = null, ArticleRequestType $type = ArticleRequestType::Edit): Article;

    /**
     * Cancel a pending request (edit, unpublish, or delete) on a published article.
     */
    public function cancelRequestEdit(User $actor, Article $article): Article;

    /**
     * Approve a pending request: Edit/Unpublish revert to Draft, Delete soft-deletes to Trash.
     */
    public function approveEditRequest(User $actor, Article $article): Article;

    /**
     * Reject a pending request while keeping the article published.
     */
    public function rejectEditRequest(User $actor, Article $article, ?string $rejectionReason = null): Article;

    /**
     * Soft-delete an article so it moves to the trash and can still be restored.
     */
    public function delete(User $actor, Article $article): void;

    /**
     * Restore a soft-deleted article from the trash.
     */
    public function restore(User $actor, Article $article): Article;

    /**
     * Permanently delete a soft-deleted article along with its cover and unshared inline images.
     *
     * @return int Number of image files removed from storage.
     */
    public function forceDelete(User $actor, Article $article): int;

    /**
     * Soft-delete multiple articles authorized for the actor.
     *
     * @param  list<int|string>  $ids
     */
    public function bulkDelete(User $actor, array $ids): int;

    /**
     * Permanently delete multiple soft-deleted articles and clean up their stored images.
     *
     * @param  list<int|string>  $ids
     * @return array{articles_count: int, files_count: int}
     */
    public function bulkForceDelete(User $actor, array $ids): array;

    /**
     * Publish multiple non-published active articles authorized for the actor.
     *
     * @param  list<int|string>  $ids
     */
    public function bulkPublish(User $actor, array $ids): int;

    /**
     * Unpublish multiple published active articles back to draft.
     *
     * @param  list<int|string>  $ids
     */
    public function bulkUnpublish(User $actor, array $ids): int;

    /**
     * Submit multiple draft active articles for admin publish review.
     *
     * @param  list<int|string>  $ids
     */
    public function bulkRequestPublish(User $actor, array $ids): int;

    /**
     * Cancel publication requests for multiple pending-review active articles.
     *
     * @param  list<int|string>  $ids
     */
    public function bulkCancelRequestPublish(User $actor, array $ids): int;
}
