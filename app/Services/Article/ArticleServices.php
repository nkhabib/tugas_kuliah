<?php

namespace App\Services\Article;

use App\Enums\ArticleEditRequestStatus;
use App\Enums\ArticleRequestType;
use App\Enums\ArticleStatus;
use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Spatie\Activitylog\Facades\Activity;
use Throwable;

class ArticleServices implements ArticleContract
{
    public const MAX_TAGS = 10;

    public const MAX_TAG_LENGTH = 30;

    public const MAX_IMAGE_DIMENSION = 6000;

    public const MAX_IMAGE_PIXELS = 25_000_000;

    public const MAX_IMAGE_BYTES = 2_097_152; // 2 MB

    /** @var list<string> High-confidence patterns for embedded scripts, PHP shells, or SVG XSS payloads. */
    private const MALICIOUS_PAYLOAD_PATTERNS = [
        '/<\?php\b/i',
        '/<\?=\s*[\$a-z_(]/i',
        '/<script[\s>\/]/i',
        '/<svg[\s>\/]/i',
        '/javascript\s*:/i',
        '/vbscript\s*:/i',
        '/\bon(?:load|error)\s*=/i',
        '/\beval\s*\(/i',
        '/\bbase64_decode\s*\(/i',
        '/\bshell_exec\s*\(/i',
        '/\bpassthru\s*\(/i',
        '/__halt_compiler\b/i',
        '/phar:\/\//i',
    ];

    private const ALLOWED_IMAGE_EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    private const EXTENSION_TO_MIME = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    /**
     * {@inheritDoc}
     */
    public function paginateForActor(User $actor, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $trash = Str::lower(trim((string) ($filters['trash'] ?? '')));

        $query = $trash === 'only'
            ? Article::onlyTrashed()
            : Article::query();

        $query->with([
            'author:id,name,email',
            'categories:id,name,slug',
            'editRequester:id,name',
            'editReviewer:id,name',
        ]);

        $this->scopeVisibleTo($query, $actor);

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';

            $query->where(function (Builder $subQuery) use ($pattern): void {
                $subQuery
                    ->where('title', 'like', $pattern)
                    ->orWhere('slug', 'like', $pattern)
                    ->orWhere('excerpt', 'like', $pattern)
                    ->orWhereHas('author', function (Builder $authorQuery) use ($pattern): void {
                        $authorQuery->where('name', 'like', $pattern);
                    });
            });
        }

        $status = Str::lower(trim((string) ($filters['status'] ?? '')));

        if (in_array($status, ArticleStatus::values(), true)) {
            $query->where('status', $status);
        }

        $categoryId = (int) ($filters['category_id'] ?? 0);

        if ($categoryId > 0) {
            $query->whereHas('categories', function (Builder $categoryQuery) use ($categoryId): void {
                $categoryQuery->where('categories.id', $categoryId);
            });
        }

        // Only actors with articles.view_all may filter by another author.
        if (Gate::forUser($actor)->allows('viewAll', Article::class)) {
            $authorId = (int) ($filters['author_id'] ?? 0);

            if ($authorId > 0) {
                $query->where('author_id', $authorId);
            }
        }

        $featured = trim((string) ($filters['featured'] ?? ''));

        match ($featured) {
            '1' => $query->where('is_featured', true),
            '0' => $query->where('is_featured', false),
            default => null,
        };

        $editRequest = Str::lower(trim((string) ($filters['edit_request'] ?? '')));

        if ($editRequest !== '') {
            $this->applyRequestFilter($query, $editRequest);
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
    public function paginateReviewQueue(User $actor, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Article::query()
            ->with([
                'author:id,name,email',
                'editor:id,name',
                'publisher:id,name',
                'deleter:id,name',
                'categories:id,name,slug',
                'editRequester:id,name,email',
                'editReviewer:id,name,email',
            ]);

        $requestType = Str::lower(trim((string) ($filters['request_type'] ?? '')));
        $this->applyRequestFilter(
            $query,
            in_array($requestType, ['publish', 'edit', 'unpublish', 'delete'], true) ? $requestType : 'any_pending',
        );

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';

            $query->where(function (Builder $subQuery) use ($pattern): void {
                $subQuery
                    ->where('title', 'like', $pattern)
                    ->orWhere('slug', 'like', $pattern)
                    ->orWhere('edit_request_reason', 'like', $pattern)
                    ->orWhereHas('author', function (Builder $authorQuery) use ($pattern): void {
                        $authorQuery->where('name', 'like', $pattern);
                    })
                    ->orWhereHas('editRequester', function (Builder $requesterQuery) use ($pattern): void {
                        $requesterQuery->where('name', 'like', $pattern);
                    });
            });
        }

        $sortBy = Str::lower(trim((string) ($filters['sort_by'] ?? '')));
        $sortDir = Str::lower(trim((string) ($filters['sort_dir'] ?? '')));

        if (! in_array($sortDir, ['asc', 'desc'], true)) {
            $query->orderByRaw('COALESCE(articles.edit_requested_at, articles.updated_at) DESC')
                ->orderByDesc('articles.id');
        } elseif ($sortBy === 'requested_at') {
            $query->orderByRaw("COALESCE(articles.edit_requested_at, articles.updated_at) {$sortDir}")
                ->orderBy('articles.id', $sortDir);
        } else {
            $this->applySorting($query, $sortBy, $sortDir);
        }

        return $query->paginate($perPage);
    }

    /**
     * {@inheritDoc}
     */
    public function getReviewQueueStats(User $actor): array
    {
        if (! $actor->can(UserPermission::PublishArticles->value)) {
            return [
                'total_count' => 0,
                'publish_count' => 0,
                'edit_count' => 0,
                'unpublish_count' => 0,
                'delete_count' => 0,
            ];
        }

        $counter = $this->counters()->global();

        return [
            'total_count' => $counter->pendingRequestsTotal(),
            'publish_count' => $counter->pending_review_count,
            'edit_count' => $counter->pending_edit_count,
            'unpublish_count' => $counter->pending_unpublish_count,
            'delete_count' => $counter->pending_delete_count,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function countPendingReviewQueue(User $actor): int
    {
        if (! $actor->can(UserPermission::PublishArticles->value)) {
            return 0;
        }

        return $this->counters()->global()->pendingRequestsTotal();
    }

    /**
     * {@inheritDoc}
     */
    public function getOverviewStatsForActor(User $actor): array
    {
        $counter = Gate::forUser($actor)->allows('viewAll', Article::class)
            ? $this->counters()->global()
            : $this->counters()->forAuthor($actor->id);

        return [
            'total_count' => $counter->total_count,
            'draft_count' => $counter->draft_count,
            'published_count' => $counter->published_count,
            'featured_count' => $counter->featured_count,
            'trashed_count' => $counter->trashed_count,
            'pending_edit_requests_count' => $counter->pendingPublishedRequestsCount(),
            'pending_requests_total' => $counter->pendingRequestsTotal(),
            'pending_publish_count' => $counter->pending_review_count,
            'pending_edit_count' => $counter->pending_edit_count,
            'pending_unpublish_count' => $counter->pending_unpublish_count,
            'pending_delete_count' => $counter->pending_delete_count,
        ];
    }

    /**
     * Resolve the article counter contract for O(1) summary table lookups.
     */
    private function counters(): ArticleCounterContract
    {
        return app(ArticleCounterContract::class);
    }

    /**
     * {@inheritDoc}
     */
    public function listAuthorsForFilter(User $actor): Collection
    {
        if (! Gate::forUser($actor)->allows('viewAll', Article::class)) {
            return new Collection;
        }

        return User::query()
            ->where(function (Builder $query): void {
                $query
                    ->whereHas('articles', static fn (Builder $articleQuery) => $articleQuery->withTrashed())
                    ->orWhereHas('roles', static fn (Builder $roleQuery) => $roleQuery
                        ->where('guard_name', 'web')
                        ->where(static function (Builder $inner): void {
                            $inner
                                ->where('name', UserRole::SuperAdmin->value)
                                ->orWhereHas('permissions', static fn (Builder $permQuery) => $permQuery
                                    ->where('name', UserPermission::CreateArticles->value));
                        }))
                    ->orWhereHas('permissions', static fn (Builder $permQuery) => $permQuery
                        ->where('guard_name', 'web')
                        ->where('name', UserPermission::CreateArticles->value));
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * {@inheritDoc}
     */
    public function findByIdWithRelations(int $id): ?Article
    {
        return Article::withTrashed()
            ->with([
                'author:id,name,email',
                'editor:id,name',
                'publisher:id,name',
                'deleter:id,name',
                'categories:id,name,slug',
                'editRequester:id,name,email',
                'editReviewer:id,name,email',
            ])
            ->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function getActiveCategories(): Collection
    {
        return Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'description']);
    }

    /**
     * {@inheritDoc}
     */
    public function isSlugAvailable(string $slug, ?int $ignoreId = null): bool
    {
        $normalized = Str::slug($slug);

        if ($normalized === '') {
            return false;
        }

        return ! Article::withTrashed()
            ->where('slug', $normalized)
            ->when($ignoreId !== null, static fn (Builder $query) => $query->where('id', '!=', $ignoreId))
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function storeInlineImage(UploadedFile $image): array
    {
        $stored = $this->validateAndStoreImage($image, Article::INLINE_IMAGE_DIRECTORY, 'inline');

        return [
            'filename' => $stored['filename'],
            'url' => route('admin.articles.media.show', ['filename' => $stored['filename']], false),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function storeImageBytes(string $rawBytes, string $directory, string $prefix): array
    {
        if ($rawBytes === '') {
            throw new InvalidArgumentException('Berkas gambar kosong.');
        }

        if (strlen($rawBytes) > self::MAX_IMAGE_BYTES) {
            throw new InvalidArgumentException('Ukuran gambar maksimal 2 MB.');
        }

        // 1. Verify actual MIME type from file contents (never trust client extension or Content-Type).
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) ($finfo->buffer($rawBytes) ?: '');
        $extension = self::ALLOWED_IMAGE_EXTENSIONS[$detectedMime] ?? null;

        if ($extension === null) {
            throw new InvalidArgumentException('Format gambar tidak didukung. Gunakan PNG, JPG, JPEG, atau WEBP.');
        }

        // 2. Verify authentic binary magic bytes match the detected MIME type.
        if (! $this->matchesImageMagicBytes($rawBytes, $detectedMime)) {
            throw new InvalidArgumentException('Header berkas gambar tidak valid atau terindikasi dipalsukan.');
        }

        // 3. Scan for embedded scripts, PHP webshells, SVG XSS, or dangerous wrappers without false-positiving on compressed pixel noise.
        $this->rejectMaliciousImagePayload($rawBytes, $detectedMime);

        // 4. Verify real image dimensions and defend against decompression/pixel bombs.
        $dimensions = @getimagesizefromstring($rawBytes);

        if ($dimensions === false || $dimensions[0] <= 0 || $dimensions[1] <= 0) {
            throw new InvalidArgumentException('Berkas yang diunggah bukan gambar raster yang valid.');
        }

        if (($dimensions['mime'] ?? '') !== $detectedMime) {
            throw new InvalidArgumentException('Metadata tipe gambar tidak konsisten dengan isi berkas.');
        }

        if ($dimensions[0] > self::MAX_IMAGE_DIMENSION || $dimensions[1] > self::MAX_IMAGE_DIMENSION) {
            throw new InvalidArgumentException('Dimensi gambar terlalu besar (maksimal '.self::MAX_IMAGE_DIMENSION.' × '.self::MAX_IMAGE_DIMENSION.' piksel).');
        }

        if (($dimensions[0] * $dimensions[1]) > self::MAX_IMAGE_PIXELS) {
            throw new InvalidArgumentException('Resolusi gambar terlalu besar (maksimal 25 megapiksel).');
        }

        // 5. Re-encode pixels into a fresh image buffer via GD to strip EXIF, comments, and trailing payloads.
        $cleanBytes = $this->reencodeCleanImage($rawBytes, $detectedMime);

        $filename = $prefix.'-'.Str::uuid().'.'.$extension;
        $storedPath = $directory.'/'.$filename;

        if (! Storage::disk(Article::STORAGE_DISK)->put($storedPath, $cleanBytes)) {
            throw new InvalidArgumentException('Gagal menyimpan berkas gambar artikel.');
        }

        return [
            'filename' => $filename,
            'path' => $storedPath,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function resolveInlineImage(string $filename): ?array
    {
        return $this->resolveStoredImage(
            Article::INLINE_IMAGE_DIRECTORY,
            $filename,
            Article::INLINE_FILENAME_PATTERN,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function resolveCoverImage(Article $article): ?array
    {
        $storedPath = trim((string) ($article->featured_image_path ?? ''));

        if ($storedPath === '' || ! str_starts_with($storedPath, Article::STORAGE_DIRECTORY.'/')) {
            return null;
        }

        return $this->resolveStoredImage(
            Article::STORAGE_DIRECTORY,
            basename($storedPath),
            Article::COVER_FILENAME_PATTERN,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function deleteInlineImages(array $filenames): void
    {
        $this->countAndDeleteInlineImages($filenames);
    }

    /**
     * {@inheritDoc}
     */
    public function create(User $author, array $data, ?UploadedFile $featuredImage = null): Article
    {
        $attributes = $this->normalizeAttributes($data);
        $this->ensureUniqueSlug($attributes['slug']);

        $categories = $this->resolveActiveCategories($data['category_ids'] ?? []);

        $storedImagePath = null;

        try {
            if ($featuredImage instanceof UploadedFile) {
                $storedImagePath = $this->storeFeaturedImage($featuredImage);
            }

            $article = DB::transaction(function () use ($author, $attributes, $categories, $storedImagePath): Article {
                $article = Article::query()->create([
                    ...$attributes,
                    'author_id' => $author->id,
                    'featured_image_path' => $storedImagePath,
                    // Step 1 always creates articles as Draft; publishing is handled in the Publish workflow.
                    'status' => ArticleStatus::Draft,
                    'published_at' => null,
                    'views_count' => 0,
                ]);

                $categoryIds = $categories->pluck('id')->all();
                $article->categories()->sync($categoryIds);

                $categoryNames = $categories->pluck('name')->values()->all();

                activity('articles')
                    ->performedOn($article)
                    ->causedBy($author)
                    ->event('categories_assigned')
                    ->withProperties([
                        'category_ids' => $categoryIds,
                        'categories' => $categoryNames,
                    ])
                    ->log("Assigned categories to article '{$article->title}'.");

                return $article->refresh()->load(['author', 'categories']);
            });

            return $article;
        } catch (Throwable $exception) {
            if ($storedImagePath !== null) {
                Storage::disk(Article::STORAGE_DISK)->delete($storedImagePath);
            }

            throw $exception;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function update(User $actor, Article $article, array $data, ?UploadedFile $featuredImage = null, bool $removeCoverImage = false): Article
    {
        if ($article->trashed()) {
            throw new InvalidArgumentException('Artikel di tempat sampah tidak dapat diedit. Pulihkan terlebih dahulu.');
        }

        if ($this->isCreatorScoped($actor) && $article->status === ArticleStatus::Published) {
            throw new InvalidArgumentException('Artikel yang sudah terbit tidak dapat diedit langsung. Ajukan izin edit ke admin terlebih dahulu.');
        }

        $attributes = $this->normalizeAttributes($data);
        $this->ensureUniqueSlug($attributes['slug'], $article->id);

        $categories = $this->resolveActiveCategories($data['category_ids'] ?? []);
        $oldCoverPath = $article->featured_image_path;
        $newCoverPath = null;
        $coverToDeleteAfterCommit = null;

        try {
            if ($featuredImage instanceof UploadedFile) {
                $newCoverPath = $this->storeFeaturedImage($featuredImage);
                $attributes['featured_image_path'] = $newCoverPath;
                $coverToDeleteAfterCommit = $oldCoverPath;
            } elseif ($removeCoverImage) {
                $attributes['featured_image_path'] = null;
                $coverToDeleteAfterCommit = $oldCoverPath;
            }

            $updated = DB::transaction(function () use ($actor, $article, $attributes, $categories): Article {
                $oldCategoryNames = $article->categories()->orderBy('name')->pluck('name')->values()->all();

                $article->fill($attributes);
                $article->updated_by = $actor->id;

                $trackedFields = [
                    'author_id', 'title', 'slug', 'excerpt', 'status', 'is_featured',
                    'allow_comments', 'tags', 'reading_time_minutes', 'featured_image_path',
                    'featured_image_alt', 'featured_image_caption', 'meta_title',
                    'meta_description', 'published_at',
                ];

                $contentChanged = $article->isDirty('content');
                $oldWordCount = $contentChanged ? Article::countWords((string) $article->getOriginal('content')) : null;
                $newWordCount = $contentChanged ? Article::countWords((string) $article->content) : null;

                $dirtyTracked = array_values(array_filter(
                    $trackedFields,
                    static fn (string $field): bool => $article->isDirty($field),
                ));

                $oldChanges = [];
                $newChanges = [];

                foreach ($dirtyTracked as $field) {
                    $oldChanges[$field] = $article->getOriginal($field);
                    $newChanges[$field] = $article->getAttribute($field);
                }

                if ($contentChanged) {
                    $oldChanges['content_words'] = $oldWordCount;
                    $newChanges['content_words'] = $newWordCount;
                }

                // Suppress automatic LogsActivity update row so content + metadata changes log as ONE complete entry.
                Activity::withoutLogging(static function () use ($article): void {
                    $article->save();
                });

                if ($dirtyTracked !== [] || $contentChanged) {
                    $eventName = $contentChanged && $dirtyTracked === [] ? 'content_updated' : 'updated';
                    $description = $eventName === 'content_updated'
                        ? "Updated content of article '{$article->title}'."
                        : "Updated article '{$article->title}'.";

                    activity('articles')
                        ->performedOn($article)
                        ->causedBy($actor)
                        ->event($eventName)
                        ->withChanges([
                            'old' => $oldChanges,
                            'attributes' => $newChanges,
                        ])
                        ->withProperties($contentChanged ? ['content_changed' => true] : [])
                        ->log($description);
                }

                $newCategoryIds = $categories->pluck('id')->all();
                $newCategoryNames = $categories->pluck('name')->values()->all();
                $article->categories()->sync($newCategoryIds);

                if ($oldCategoryNames !== $newCategoryNames) {
                    activity('articles')
                        ->performedOn($article)
                        ->causedBy($actor)
                        ->event('categories_assigned')
                        ->withChanges([
                            'old' => ['categories' => $oldCategoryNames],
                            'attributes' => ['categories' => $newCategoryNames],
                        ])
                        ->log("Updated categories for article '{$article->title}'.");
                }

                return $article->refresh()->load(['author', 'categories']);
            });

            if (is_string($coverToDeleteAfterCommit) && $coverToDeleteAfterCommit !== '' && $coverToDeleteAfterCommit !== $updated->featured_image_path) {
                Storage::disk(Article::STORAGE_DISK)->delete($coverToDeleteAfterCommit);
            }

            return $updated;
        } catch (Throwable $exception) {
            if ($newCoverPath !== null) {
                Storage::disk(Article::STORAGE_DISK)->delete($newCoverPath);
            }

            throw $exception;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function publish(User $actor, Article $article): Article
    {
        if ($article->trashed()) {
            throw new InvalidArgumentException('Artikel di tempat sampah tidak dapat diterbitkan. Pulihkan terlebih dahulu.');
        }

        if ($article->status === ArticleStatus::Published) {
            throw new InvalidArgumentException('Artikel ini sudah berstatus terbit.');
        }

        return $this->applyStatusTransition(
            actor: $actor,
            article: $article,
            targetStatus: ArticleStatus::Published,
            publishedAt: now(),
            event: 'published',
            description: "Published article '{$article->title}'.",
            clearEditRequest: true,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function unpublish(User $actor, Article $article): Article
    {
        if ($article->trashed()) {
            throw new InvalidArgumentException('Artikel di tempat sampah tidak dapat dibatalkan terbitnya.');
        }

        if ($article->status !== ArticleStatus::Published) {
            throw new InvalidArgumentException('Hanya artikel berstatus Terbit yang dapat di-unpublish.');
        }

        return $this->applyStatusTransition(
            actor: $actor,
            article: $article,
            targetStatus: ArticleStatus::Draft,
            publishedAt: null,
            event: 'unpublished',
            description: "Unpublished article '{$article->title}'.",
            clearEditRequest: true,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function requestPublish(User $actor, Article $article): Article
    {
        if ($article->trashed()) {
            throw new InvalidArgumentException('Artikel di tempat sampah tidak dapat diajukan untuk terbit.');
        }

        if ($article->status !== ArticleStatus::Draft) {
            throw new InvalidArgumentException('Hanya artikel berstatus Draft yang dapat diajukan untuk diterbitkan.');
        }

        return $this->applyStatusTransition(
            actor: $actor,
            article: $article,
            targetStatus: ArticleStatus::PendingReview,
            publishedAt: $article->published_at,
            event: 'publish_requested',
            description: "Requested publication for article '{$article->title}'.",
        );
    }

    /**
     * {@inheritDoc}
     */
    public function cancelRequestPublish(User $actor, Article $article): Article
    {
        if ($article->trashed()) {
            throw new InvalidArgumentException('Artikel di tempat sampah tidak dapat dibatalkan pengajuan terbitnya.');
        }

        if ($article->status !== ArticleStatus::PendingReview) {
            throw new InvalidArgumentException('Hanya artikel berstatus Menunggu Review yang dapat dibatalkan pengajuannya.');
        }

        return $this->applyStatusTransition(
            actor: $actor,
            article: $article,
            targetStatus: ArticleStatus::Draft,
            publishedAt: $article->published_at,
            event: 'publish_request_cancelled',
            description: "Cancelled publication request for article '{$article->title}'.",
        );
    }

    /**
     * {@inheritDoc}
     */
    public function rejectPublishRequest(User $actor, Article $article, ?string $rejectionReason = null): Article
    {
        if ($article->trashed()) {
            throw new InvalidArgumentException('Artikel di tempat sampah tidak dapat dikembalikan ke draft.');
        }

        if ($article->status !== ArticleStatus::PendingReview) {
            throw new InvalidArgumentException('Hanya artikel berstatus Menunggu Review yang dapat dikembalikan ke draft.');
        }

        $cleanReason = $this->normalizeOptionalNote($rejectionReason);

        return DB::transaction(function () use ($actor, $article, $cleanReason): Article {
            $oldStatus = $article->status->value;

            $article->forceFill([
                'status' => ArticleStatus::Draft,
                'edit_request_rejection_reason' => $cleanReason,
            ])->save();

            activity('articles')
                ->performedOn($article)
                ->causedBy($actor)
                ->event('publish_rejected')
                ->withChanges([
                    'old' => ['status' => $oldStatus],
                    'attributes' => [
                        'status' => ArticleStatus::Draft->value,
                        'reason' => $cleanReason,
                    ],
                ])
                ->log("Returned article '{$article->title}' from review back to draft.");

            return $article->refresh()->load(['author', 'categories']);
        });
    }

    /**
     * {@inheritDoc}
     */
    public function requestEdit(User $actor, Article $article, ?string $reason = null, ArticleRequestType $type = ArticleRequestType::Edit): Article
    {
        if ($article->trashed()) {
            throw new InvalidArgumentException('Artikel di tempat sampah tidak dapat diajukan perubahan.');
        }

        if ($article->status !== ArticleStatus::Published) {
            throw new InvalidArgumentException('Pengajuan edit, unpublish, atau hapus hanya berlaku untuk artikel berstatus Terbit.');
        }

        if (! $this->isCreatorScoped($actor)) {
            throw new InvalidArgumentException('Anda memiliki akses untuk mengelola artikel ini secara langsung tanpa pengajuan.');
        }

        if ($article->edit_request_status === ArticleEditRequestStatus::Pending) {
            throw new InvalidArgumentException('Masih ada pengajuan untuk artikel ini yang menunggu persetujuan admin.');
        }

        $cleanReason = $this->normalizeOptionalNote($reason);

        return DB::transaction(function () use ($actor, $article, $cleanReason, $type): Article {
            $oldStatus = $article->edit_request_status?->value;

            $article->forceFill([
                'edit_request_status' => ArticleEditRequestStatus::Pending,
                'edit_request_type' => $type,
                'edit_request_reason' => $cleanReason,
                'edit_requested_by' => $actor->id,
                'edit_requested_at' => now(),
                'edit_request_reviewed_by' => null,
                'edit_request_reviewed_at' => null,
                'edit_request_rejection_reason' => null,
            ])->save();

            activity('articles')
                ->performedOn($article)
                ->causedBy($actor)
                ->event($type->value.'_requested')
                ->withChanges([
                    'old' => ['edit_request_status' => $oldStatus],
                    'attributes' => [
                        'edit_request_status' => ArticleEditRequestStatus::Pending->value,
                        'edit_request_type' => $type->value,
                        'edit_request_reason' => $cleanReason,
                    ],
                ])
                ->log("Requested {$type->value} for published article '{$article->title}'.");

            return $article->refresh()->load(['author', 'categories', 'editRequester', 'editReviewer']);
        });
    }

    /**
     * {@inheritDoc}
     */
    public function cancelRequestEdit(User $actor, Article $article): Article
    {
        if ($article->trashed()) {
            throw new InvalidArgumentException('Artikel di tempat sampah tidak dapat dibatalkan pengajuannya.');
        }

        if ($article->status !== ArticleStatus::Published || $article->edit_request_status !== ArticleEditRequestStatus::Pending) {
            throw new InvalidArgumentException('Tidak ada pengajuan aktif yang dapat dibatalkan.');
        }

        $type = $article->effectiveRequestType();

        return DB::transaction(function () use ($actor, $article, $type): Article {
            $this->clearEditRequestAttributes($article);
            $article->save();

            activity('articles')
                ->performedOn($article)
                ->causedBy($actor)
                ->event($type->eventPrefix().'_cancelled')
                ->withChanges([
                    'old' => [
                        'edit_request_status' => ArticleEditRequestStatus::Pending->value,
                        'edit_request_type' => $type->value,
                    ],
                    'attributes' => [
                        'edit_request_status' => null,
                        'edit_request_type' => null,
                    ],
                ])
                ->log("Cancelled {$type->value} request for published article '{$article->title}'.");

            return $article->refresh()->load(['author', 'categories', 'editRequester', 'editReviewer']);
        });
    }

    /**
     * {@inheritDoc}
     */
    public function approveEditRequest(User $actor, Article $article): Article
    {
        if ($article->trashed()) {
            throw new InvalidArgumentException('Artikel di tempat sampah tidak dapat disetujui pengajuannya.');
        }

        if ($article->status !== ArticleStatus::Published || $article->edit_request_status !== ArticleEditRequestStatus::Pending) {
            throw new InvalidArgumentException('Hanya pengajuan yang sedang menunggu persetujuan yang dapat disetujui.');
        }

        $type = $article->effectiveRequestType();

        return DB::transaction(function () use ($actor, $article, $type): Article {
            $oldStatus = $article->status->value;

            if ($type === ArticleRequestType::Delete) {
                $article->forceFill([
                    'edit_request_status' => ArticleEditRequestStatus::Approved,
                    'edit_request_type' => $type,
                    'edit_request_reviewed_by' => $actor->id,
                    'edit_request_reviewed_at' => now(),
                    'edit_request_rejection_reason' => null,
                    'deleted_by' => $actor->id,
                ])->save();

                activity('articles')
                    ->performedOn($article)
                    ->causedBy($actor)
                    ->event($type->eventPrefix().'_approved')
                    ->withChanges([
                        'old' => [
                            'edit_request_status' => ArticleEditRequestStatus::Pending->value,
                            'edit_request_type' => $type->value,
                        ],
                        'attributes' => [
                            'edit_request_status' => ArticleEditRequestStatus::Approved->value,
                            'deleted' => true,
                        ],
                    ])
                    ->log("Approved delete request for article '{$article->title}' and moved to trash.");

                $article->delete();

                return $article->refresh()->load(['author', 'categories', 'editRequester', 'editReviewer']);
            }

            $article->forceFill([
                'status' => ArticleStatus::Draft,
                'published_at' => null,
                'edit_request_status' => ArticleEditRequestStatus::Approved,
                'edit_request_type' => $type,
                'edit_request_reviewed_by' => $actor->id,
                'edit_request_reviewed_at' => now(),
                'edit_request_rejection_reason' => null,
            ])->save();

            activity('articles')
                ->performedOn($article)
                ->causedBy($actor)
                ->event($type->eventPrefix().'_approved')
                ->withChanges([
                    'old' => [
                        'status' => $oldStatus,
                        'edit_request_status' => ArticleEditRequestStatus::Pending->value,
                        'edit_request_type' => $type->value,
                    ],
                    'attributes' => [
                        'status' => ArticleStatus::Draft->value,
                        'edit_request_status' => ArticleEditRequestStatus::Approved->value,
                    ],
                ])
                ->log("Approved {$type->value} request for article '{$article->title}' and reverted to draft.");

            return $article->refresh()->load(['author', 'categories', 'editRequester', 'editReviewer']);
        });
    }

    /**
     * {@inheritDoc}
     */
    public function rejectEditRequest(User $actor, Article $article, ?string $rejectionReason = null): Article
    {
        if ($article->trashed()) {
            throw new InvalidArgumentException('Artikel di tempat sampah tidak dapat ditolak pengajuannya.');
        }

        if ($article->status !== ArticleStatus::Published || $article->edit_request_status !== ArticleEditRequestStatus::Pending) {
            throw new InvalidArgumentException('Hanya pengajuan yang sedang menunggu persetujuan yang dapat ditolak.');
        }

        $type = $article->effectiveRequestType();
        $cleanReason = $this->normalizeOptionalNote($rejectionReason);

        return DB::transaction(function () use ($actor, $article, $type, $cleanReason): Article {
            $article->forceFill([
                'edit_request_status' => ArticleEditRequestStatus::Rejected,
                'edit_request_type' => $type,
                'edit_request_reviewed_by' => $actor->id,
                'edit_request_reviewed_at' => now(),
                'edit_request_rejection_reason' => $cleanReason,
            ])->save();

            activity('articles')
                ->performedOn($article)
                ->causedBy($actor)
                ->event($type->eventPrefix().'_rejected')
                ->withChanges([
                    'old' => [
                        'edit_request_status' => ArticleEditRequestStatus::Pending->value,
                        'edit_request_type' => $type->value,
                    ],
                    'attributes' => [
                        'edit_request_status' => ArticleEditRequestStatus::Rejected->value,
                        'edit_request_rejection_reason' => $cleanReason,
                    ],
                ])
                ->log("Rejected {$type->value} request for published article '{$article->title}'.");

            return $article->refresh()->load(['author', 'categories', 'editRequester', 'editReviewer']);
        });
    }

    /**
     * {@inheritDoc}
     */
    public function delete(User $actor, Article $article): void
    {
        if ($article->trashed()) {
            throw new InvalidArgumentException('Artikel ini sudah berada di tempat sampah.');
        }

        if ($this->isCreatorScoped($actor) && $article->status === ArticleStatus::Published) {
            throw new InvalidArgumentException('Artikel yang sudah terbit hanya dapat dihapus oleh admin.');
        }

        DB::transaction(function () use ($actor, $article): void {
            $article->forceFill(['deleted_by' => $actor->id])->saveQuietly();
            $article->delete();
        });
    }

    /**
     * {@inheritDoc}
     */
    public function restore(User $actor, Article $article): Article
    {
        if (! $article->trashed()) {
            throw new InvalidArgumentException('Artikel ini tidak berada di tempat sampah.');
        }

        if ($this->isCreatorScoped($actor) && $article->status === ArticleStatus::Published) {
            throw new InvalidArgumentException('Artikel yang sudah terbit hanya dapat dipulihkan oleh admin.');
        }

        return DB::transaction(function () use ($article): Article {
            $article->forceFill(['deleted_by' => null])->saveQuietly();
            $article->restore();

            return $article->refresh();
        });
    }

    /**
     * {@inheritDoc}
     */
    public function forceDelete(User $actor, Article $article): int
    {
        if (! $article->trashed()) {
            throw new InvalidArgumentException('Pindahkan artikel ke tempat sampah terlebih dahulu sebelum dihapus permanen.');
        }

        if ($this->isCreatorScoped($actor) && $article->status === ArticleStatus::Published) {
            throw new InvalidArgumentException('Artikel yang sudah terbit hanya dapat dihapus permanen oleh admin.');
        }

        $result = $this->forceDeleteCollection($actor, [$article]);

        return $result['files_count'];
    }

    /**
     * {@inheritDoc}
     */
    public function bulkDelete(User $actor, array $ids): int
    {
        $cleanIds = $this->normalizeIds($ids);

        if ($cleanIds === []) {
            throw new InvalidArgumentException('Pilih minimal satu artikel.');
        }

        $articles = Article::query()->whereIn('id', $cleanIds)->get();
        $authorized = $articles->filter(static fn (Article $article): bool => Gate::forUser($actor)->allows('delete', $article));

        if ($authorized->isEmpty()) {
            throw new InvalidArgumentException('Tidak ada artikel yang diizinkan untuk dihapus. Artikel yang sudah terbit hanya dapat dihapus oleh admin.');
        }

        return DB::transaction(function () use ($actor, $authorized): int {
            foreach ($authorized as $article) {
                $article->forceFill(['deleted_by' => $actor->id])->saveQuietly();
                $article->delete();
            }

            return $authorized->count();
        });
    }

    /**
     * {@inheritDoc}
     */
    public function bulkForceDelete(User $actor, array $ids): array
    {
        $cleanIds = $this->normalizeIds($ids);

        if ($cleanIds === []) {
            throw new InvalidArgumentException('Pilih minimal satu artikel di tempat sampah.');
        }

        $articles = Article::onlyTrashed()->whereIn('id', $cleanIds)->get();
        $authorized = $articles
            ->filter(static fn (Article $article): bool => Gate::forUser($actor)->allows('forceDelete', $article))
            ->values()
            ->all();

        if ($authorized === []) {
            throw new InvalidArgumentException('Tidak ada artikel di tempat sampah yang diizinkan untuk dihapus permanen.');
        }

        return $this->forceDeleteCollection($actor, $authorized);
    }

    /**
     * {@inheritDoc}
     */
    public function bulkPublish(User $actor, array $ids): int
    {
        return $this->bulkTransitionStatus(
            actor: $actor,
            ids: $ids,
            ability: 'publish',
            eligible: static fn (Article $article): bool => $article->status !== ArticleStatus::Published,
            targetStatus: ArticleStatus::Published,
            event: 'published',
            emptyMessage: 'Tidak ada artikel belum terbit yang diizinkan untuk dipublikasikan.',
            publishedAtResolver: static fn (): mixed => now(),
            descriptionBuilder: static fn (Article $article): string => "Published article '{$article->title}'.",
            clearEditRequest: true,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function bulkUnpublish(User $actor, array $ids): int
    {
        return $this->bulkTransitionStatus(
            actor: $actor,
            ids: $ids,
            ability: 'unpublish',
            eligible: static fn (Article $article): bool => $article->status === ArticleStatus::Published,
            targetStatus: ArticleStatus::Draft,
            event: 'unpublished',
            emptyMessage: 'Tidak ada artikel berstatus Terbit yang diizinkan untuk di-unpublish.',
            publishedAtResolver: static fn (): mixed => null,
            descriptionBuilder: static fn (Article $article): string => "Unpublished article '{$article->title}'.",
            clearEditRequest: true,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function bulkRequestPublish(User $actor, array $ids): int
    {
        return $this->bulkTransitionStatus(
            actor: $actor,
            ids: $ids,
            ability: 'requestPublish',
            eligible: static fn (Article $article): bool => $article->status === ArticleStatus::Draft,
            targetStatus: ArticleStatus::PendingReview,
            event: 'publish_requested',
            emptyMessage: 'Tidak ada artikel berstatus Draft yang diizinkan untuk diajukan publish.',
            publishedAtResolver: static fn (Article $article): mixed => $article->published_at,
            descriptionBuilder: static fn (Article $article): string => "Requested publication for article '{$article->title}'.",
        );
    }

    /**
     * {@inheritDoc}
     */
    public function bulkCancelRequestPublish(User $actor, array $ids): int
    {
        return $this->bulkTransitionStatus(
            actor: $actor,
            ids: $ids,
            ability: 'cancelRequestPublish',
            eligible: static fn (Article $article): bool => $article->status === ArticleStatus::PendingReview,
            targetStatus: ArticleStatus::Draft,
            event: 'publish_request_cancelled',
            emptyMessage: 'Tidak ada artikel berstatus Menunggu Review yang diizinkan untuk dibatalkan pengajuannya.',
            publishedAtResolver: static fn (Article $article): mixed => $article->published_at,
            descriptionBuilder: static fn (Article $article): string => "Cancelled publication request for article '{$article->title}'.",
        );
    }

    /**
     * Persist a single article status transition with a clean English activity log entry.
     */
    private function applyStatusTransition(
        User $actor,
        Article $article,
        ArticleStatus $targetStatus,
        mixed $publishedAt,
        string $event,
        string $description,
        bool $clearEditRequest = false,
    ): Article {
        return DB::transaction(function () use ($actor, $article, $targetStatus, $publishedAt, $event, $description, $clearEditRequest): Article {
            $oldStatus = $article->status->value;

            $article->status = $targetStatus;
            $article->published_at = $publishedAt;

            if ($targetStatus === ArticleStatus::Published) {
                $article->published_by = $actor->id;
            } elseif ($event === 'unpublished') {
                $article->published_by = null;
            }

            if ($clearEditRequest) {
                $this->clearEditRequestAttributes($article);
            }

            $article->save();

            activity('articles')
                ->performedOn($article)
                ->causedBy($actor)
                ->event($event)
                ->withChanges([
                    'old' => ['status' => $oldStatus],
                    'attributes' => ['status' => $targetStatus->value],
                ])
                ->log($description);

            return $article->refresh();
        });
    }

    /**
     * Reset all edit-request workflow fields back to null on the given article instance.
     */
    private function clearEditRequestAttributes(Article $article): void
    {
        $article->forceFill([
            'edit_request_status' => null,
            'edit_request_type' => null,
            'edit_request_reason' => null,
            'edit_requested_by' => null,
            'edit_requested_at' => null,
            'edit_request_reviewed_by' => null,
            'edit_request_reviewed_at' => null,
            'edit_request_rejection_reason' => null,
        ]);
    }

    /**
     * Identify users scoped to their own articles who cannot publish directly (Creators).
     */
    private function isCreatorScoped(User $actor): bool
    {
        return ! $actor->can(UserPermission::ViewAllArticles->value)
            && ! $actor->can(UserPermission::PublishArticles->value);
    }

    /**
     * Normalize optional edit-request or rejection notes to trimmed nullable text (max 500 chars).
     */
    private function normalizeOptionalNote(?string $note): ?string
    {
        $trimmed = trim((string) $note);

        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, 500);
    }

    /**
     * Shared transactional status transition for bulk article actions with per-record policy checks.
     *
     * @param  list<int|string>  $ids
     * @param  callable(Article): bool  $eligible
     * @param  callable(Article): mixed  $publishedAtResolver
     * @param  callable(Article): string  $descriptionBuilder
     */
    private function bulkTransitionStatus(
        User $actor,
        array $ids,
        string $ability,
        callable $eligible,
        ArticleStatus $targetStatus,
        string $event,
        string $emptyMessage,
        callable $publishedAtResolver,
        callable $descriptionBuilder,
        bool $clearEditRequest = false,
    ): int {
        $cleanIds = $this->normalizeIds($ids);

        if ($cleanIds === []) {
            throw new InvalidArgumentException('Pilih minimal satu artikel terlebih dahulu.');
        }

        $authorized = Article::query()
            ->whereIn('id', $cleanIds)
            ->get()
            ->filter(static fn (Article $article): bool => $eligible($article) && Gate::forUser($actor)->allows($ability, $article));

        if ($authorized->isEmpty()) {
            throw new InvalidArgumentException($emptyMessage);
        }

        return DB::transaction(function () use ($actor, $authorized, $targetStatus, $event, $publishedAtResolver, $descriptionBuilder, $clearEditRequest): int {
            foreach ($authorized as $article) {
                $this->applyStatusTransition(
                    actor: $actor,
                    article: $article,
                    targetStatus: $targetStatus,
                    publishedAt: $publishedAtResolver($article),
                    event: $event,
                    description: $descriptionBuilder($article),
                    clearEditRequest: $clearEditRequest,
                );
            }

            return $authorized->count();
        });
    }

    /**
     * Permanently delete a list of trashed articles inside a transaction, then remove unshared image files.
     *
     * @param  list<Article>  $articles
     * @return array{articles_count: int, files_count: int}
     */
    private function forceDeleteCollection(User $actor, array $articles): array
    {
        $deletingIds = array_map(static fn (Article $article): int => $article->id, $articles);
        $coverPaths = [];
        $candidateInlineFiles = [];
        $auditMeta = [];

        foreach ($articles as $article) {
            if (is_string($article->featured_image_path) && $article->featured_image_path !== '') {
                $coverPaths[] = $article->featured_image_path;
            }

            foreach (Article::extractInlineImageFilenames($article->content) as $filename) {
                $candidateInlineFiles[$filename] = true;
            }

            $auditMeta[$article->id] = [
                'title' => $article->title,
                'slug' => $article->slug,
            ];
        }

        // Remove rows first inside a DB transaction so a failed delete never destroys live images.
        DB::transaction(function () use ($articles): void {
            foreach ($articles as $article) {
                $article->categories()->detach();
                $article->forceDelete();
            }
        });

        $inlineToDelete = [];

        foreach (array_keys($candidateInlineFiles) as $filename) {
            $stillReferenced = Article::withTrashed()
                ->whereNotIn('id', $deletingIds)
                ->where('content', 'like', '%'.addcslashes($filename, '%_\\').'%')
                ->exists();

            if (! $stillReferenced) {
                $inlineToDelete[] = $filename;
            }
        }

        $deletedFilesCount = $this->deleteCoverFiles($coverPaths) + $this->countAndDeleteInlineImages($inlineToDelete);

        foreach ($auditMeta as $id => $meta) {
            activity('articles')
                ->causedBy($actor)
                ->event('force_deleted')
                ->withProperties([
                    'article_id' => $id,
                    'title' => $meta['title'],
                    'slug' => $meta['slug'],
                ])
                ->log("Permanently deleted article '{$meta['title']}'.");
        }

        return [
            'articles_count' => count($articles),
            'files_count' => $deletedFilesCount,
        ];
    }

    /**
     * Normalize and deduplicate a raw list of numeric article IDs.
     *
     * @param  array<int, int|string>  $ids
     * @return list<int>
     */
    private function normalizeIds(array $ids): array
    {
        return collect($ids)
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Safely delete validated cover image paths from private storage.
     *
     * @param  list<string>  $paths
     */
    private function deleteCoverFiles(array $paths): int
    {
        $disk = Storage::disk(Article::STORAGE_DISK);
        $deleted = 0;

        foreach (array_unique($paths) as $path) {
            if (! str_starts_with($path, Article::STORAGE_DIRECTORY.'/')) {
                continue;
            }

            if (preg_match(Article::COVER_FILENAME_PATTERN, basename($path)) !== 1) {
                continue;
            }

            try {
                if ($disk->exists($path) && $disk->delete($path)) {
                    $deleted++;
                }
            } catch (Throwable $exception) {
                Log::warning('Failed to delete article cover image.', [
                    'path' => $path,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $deleted;
    }

    /**
     * Safely delete validated inline image files and return how many files were removed.
     *
     * @param  list<string>  $filenames
     */
    private function countAndDeleteInlineImages(array $filenames): int
    {
        $disk = Storage::disk(Article::STORAGE_DISK);
        $deleted = 0;

        foreach (array_unique($filenames) as $filename) {
            if (! is_string($filename) || preg_match(Article::INLINE_FILENAME_PATTERN, $filename) !== 1) {
                continue;
            }

            $relativePath = Article::INLINE_IMAGE_DIRECTORY.'/'.$filename;

            try {
                if ($disk->exists($relativePath) && $disk->delete($relativePath)) {
                    $deleted++;
                }
            } catch (Throwable $exception) {
                Log::warning('Failed to delete article inline image.', [
                    'path' => $relativePath,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $deleted;
    }

    /**
     * Normalize article scalar attributes and compute reading time automatically.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeAttributes(array $data): array
    {
        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '') {
            throw new InvalidArgumentException('Judul artikel wajib diisi.');
        }

        if (mb_strlen($title) > 200) {
            throw new InvalidArgumentException('Judul artikel maksimal 200 karakter.');
        }

        $rawSlug = trim((string) ($data['slug'] ?? ''));
        $slug = Str::slug($rawSlug !== '' ? $rawSlug : $title);

        if ($slug === '') {
            throw new InvalidArgumentException('Slug artikel tidak valid.');
        }

        if (mb_strlen($slug) > 220) {
            throw new InvalidArgumentException('Slug artikel maksimal 220 karakter.');
        }

        $content = trim((string) ($data['content'] ?? ''));

        if ($content === '') {
            throw new InvalidArgumentException('Isi artikel wajib diisi.');
        }

        if (preg_match('/!\[[^\]]*\]\(\s*(?:blob:|data:)/i', $content) === 1) {
            throw new InvalidArgumentException('Masih ada gambar sementara yang belum selesai diunggah. Silakan simpan ulang.');
        }

        $excerpt = $this->nullableTrim($data['excerpt'] ?? null);
        $featuredImageAlt = $this->nullableTrim($data['featured_image_alt'] ?? null);
        $featuredImageCaption = $this->nullableTrim($data['featured_image_caption'] ?? null);
        $metaTitle = $this->nullableTrim($data['meta_title'] ?? null);
        $metaDescription = $this->nullableTrim($data['meta_description'] ?? null);
        $tags = $this->normalizeTags($data['tags'] ?? null);

        return [
            'title' => $title,
            'slug' => $slug,
            'excerpt' => $excerpt,
            'content' => $content,
            'featured_image_alt' => $featuredImageAlt,
            'featured_image_caption' => $featuredImageCaption,
            'is_featured' => (bool) ($data['is_featured'] ?? false),
            'allow_comments' => (bool) ($data['allow_comments'] ?? true),
            'tags' => $tags !== [] ? $tags : null,
            'reading_time_minutes' => Article::estimateReadingTime($content),
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
        ];
    }

    /**
     * Ensure slug is unique across both active and soft-deleted articles.
     */
    private function ensureUniqueSlug(string $slug, ?int $ignoreId = null): void
    {
        $existing = Article::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId !== null, static fn (Builder $query) => $query->where('id', '!=', $ignoreId))
            ->first(['id', 'deleted_at']);

        if ($existing === null) {
            return;
        }

        if ($existing->trashed()) {
            throw new InvalidArgumentException('Slug artikel sudah digunakan oleh artikel di tempat sampah. Gunakan slug lain.');
        }

        throw new InvalidArgumentException('Slug artikel sudah digunakan. Silakan ubah slug agar unik.');
    }

    /**
     * Validate and resolve selected category IDs to active Category models.
     *
     * @param  array<int, int|string>  $rawCategoryIds
     * @return Collection<int, Category>
     */
    private function resolveActiveCategories(array $rawCategoryIds): Collection
    {
        $categoryIds = collect($rawCategoryIds)
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($categoryIds === []) {
            throw new InvalidArgumentException('Pilih minimal satu kategori aktif untuk artikel.');
        }

        $categories = Category::query()
            ->whereIn('id', $categoryIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        if ($categories->count() !== count($categoryIds)) {
            throw new InvalidArgumentException('Satu atau lebih kategori yang dipilih tidak ditemukan atau sedang nonaktif.');
        }

        return $categories;
    }

    /**
     * Clean, deduplicate, and bound article tags.
     *
     * @return list<string>
     */
    private function normalizeTags(mixed $rawTags): array
    {
        $items = match (true) {
            is_array($rawTags) => $rawTags,
            is_string($rawTags) => explode(',', $rawTags),
            default => [],
        };

        $normalized = [];
        $seen = [];

        foreach ($items as $item) {
            if (! is_string($item)) {
                continue;
            }

            $tag = trim((string) preg_replace('/\s+/u', ' ', $item));

            if ($tag === '') {
                continue;
            }

            $tag = mb_substr($tag, 0, self::MAX_TAG_LENGTH);
            $key = Str::lower($tag);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $normalized[] = $tag;

            if (count($normalized) >= self::MAX_TAGS) {
                break;
            }
        }

        return $normalized;
    }

    /**
     * Store a validated cover image in private storage with a safe UUID filename.
     */
    private function storeFeaturedImage(UploadedFile $file): string
    {
        return $this->validateAndStoreImage($file, Article::STORAGE_DIRECTORY, 'cover')['path'];
    }

    /**
     * Strictly validate a raster image (size, MIME, magic bytes, dimensions, script scan),
     * re-encode pixels via GD to strip metadata/EXIF/trailing payloads, and store on private disk.
     *
     * @return array{filename: string, path: string}
     */
    private function validateAndStoreImage(UploadedFile $file, string $directory, string $prefix): array
    {
        if (! $file->isValid()) {
            throw new InvalidArgumentException('Berkas gambar gagal diunggah atau rusak.');
        }

        $realPath = $file->getRealPath();

        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            throw new InvalidArgumentException('Berkas gambar tidak dapat dibaca.');
        }

        $rawBytes = file_get_contents($realPath);

        if (! is_string($rawBytes) || $rawBytes === '') {
            throw new InvalidArgumentException('Berkas gambar kosong.');
        }

        return $this->storeImageBytes($rawBytes, $directory, $prefix);
    }

    /**
     * Confirm binary file signature matches the declared raster image MIME type.
     */
    private function matchesImageMagicBytes(string $bytes, string $mime): bool
    {
        return match ($mime) {
            'image/png' => str_starts_with($bytes, "\x89PNG\r\n\x1a\n"),
            'image/jpeg' => str_starts_with($bytes, "\xFF\xD8\xFF"),
            'image/webp' => strlen($bytes) >= 12
                && substr($bytes, 0, 4) === 'RIFF'
                && substr($bytes, 8, 4) === 'WEBP',
            default => false,
        };
    }

    /**
     * Reject image files containing embedded script, PHP shell, or SVG payload patterns
     * inside metadata chunks or trailing EOF bytes — never regex-scanning compressed pixel streams
     * (which causes false positives on legitimate screenshots).
     * GD re-encoding afterwards also destroys all metadata, comments, and trailing bytes.
     */
    private function rejectMaliciousImagePayload(string $bytes, string $mime): void
    {
        $targets = $this->extractNonPixelScanTargets($bytes, $mime);

        foreach ($targets as $section => $payload) {
            if ($payload === '') {
                continue;
            }

            $isTrailing = $section === 'trailing_eof';

            if ($isTrailing && (stripos($payload, '<?=') !== false || stripos($payload, '<?php') !== false || stripos($payload, '<script') !== false || stripos($payload, '<svg') !== false)) {
                Log::warning('Image upload rejected due to malicious trailing payload.', [
                    'mime' => $mime,
                    'section' => $section,
                ]);

                throw new InvalidArgumentException('Berkas gambar ditolak karena mengandung pola skrip atau konten berbahaya.');
            }

            foreach (self::MALICIOUS_PAYLOAD_PATTERNS as $pattern) {
                if (preg_match($pattern, $payload) === 1) {
                    Log::warning('Image upload rejected due to suspicious metadata payload.', [
                        'mime' => $mime,
                        'section' => $section,
                        'pattern' => $pattern,
                    ]);

                    throw new InvalidArgumentException('Berkas gambar ditolak karena mengandung pola skrip atau konten berbahaya.');
                }
            }
        }
    }

    /**
     * Extract non-pixel metadata chunks and trailing EOF bytes for script scanning.
     *
     * @return array<string, string>
     */
    private function extractNonPixelScanTargets(string $bytes, string $mime): array
    {
        return match ($mime) {
            'image/png' => $this->extractPngMetadataTargets($bytes),
            'image/jpeg' => $this->extractJpegMetadataTargets($bytes),
            'image/webp' => $this->extractWebpMetadataTargets($bytes),
            default => [],
        };
    }

    /**
     * Parse PNG chunks, skipping compressed pixel chunks (IDAT) and returning metadata/trailing bytes.
     *
     * @return array<string, string>
     */
    private function extractPngMetadataTargets(string $bytes): array
    {
        $targets = [];
        $length = strlen($bytes);
        $offset = 8; // Skip 8-byte PNG signature
        $chunkIndex = 0;

        while ($offset + 8 <= $length) {
            $unpacked = unpack('Nlen', substr($bytes, $offset, 4));
            $chunkLen = (int) ($unpacked['len'] ?? -1);
            $chunkType = substr($bytes, $offset + 4, 4);
            $dataStart = $offset + 8;

            if ($chunkLen < 0 || $dataStart + $chunkLen + 4 > $length) {
                break;
            }

            $data = substr($bytes, $dataStart, $chunkLen);
            $offset = $dataStart + $chunkLen + 4; // Skip data + 4-byte CRC

            if ($chunkType === 'IEND') {
                if ($offset < $length) {
                    $targets['trailing_eof'] = substr($bytes, $offset);
                }

                break;
            }

            // Skip pure compressed pixel data (IDAT), binary ICC profile (iCCP), and fixed structural/palette chunks.
            if (in_array($chunkType, ['IDAT', 'IHDR', 'PLTE', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'pHYs', 'sBIT', 'bKGD', 'hIST', 'tIME'], true)) {
                continue;
            }

            if ($chunkType === 'zTXt') {
                $nullPos = strpos($data, "\x00");
                if ($nullPos !== false && $nullPos + 2 < strlen($data)) {
                    $inflated = @gzuncompress(substr($data, $nullPos + 2), 262_144);
                    if (is_string($inflated)) {
                        $data = substr($data, 0, $nullPos)."\n".$inflated;
                    }
                }
            }

            $targets["png_{$chunkType}_{$chunkIndex}"] = $data;
            $chunkIndex++;
        }

        return $targets;
    }

    /**
     * Parse JPEG header segments before SOS (entropy-coded pixels) plus trailing bytes after EOI.
     *
     * @return array<string, string>
     */
    private function extractJpegMetadataTargets(string $bytes): array
    {
        $targets = [];
        $length = strlen($bytes);
        $offset = 2; // Skip SOI (FF D8)
        $segIndex = 0;

        while ($offset + 1 < $length) {
            if (ord($bytes[$offset]) !== 0xFF) {
                break;
            }

            while ($offset < $length && ord($bytes[$offset]) === 0xFF) {
                $offset++;
            }

            if ($offset >= $length) {
                break;
            }

            $marker = ord($bytes[$offset]);
            $offset++;

            // Start of Scan (DA) marks compressed pixel stream; stop scanning header segments.
            if ($marker === 0xDA || $marker === 0xD9) {
                break;
            }

            // Standalone markers with no payload length.
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) {
                continue;
            }

            if ($offset + 2 > $length) {
                break;
            }

            $unpacked = unpack('nlen', substr($bytes, $offset, 2));
            $segLen = (int) ($unpacked['len'] ?? 0);

            if ($segLen < 2 || $offset + $segLen > $length) {
                break;
            }

            $payload = substr($bytes, $offset + 2, $segLen - 2);
            $offset += $segLen;

            // Scan APP0–APP15 (EXIF/XMP) and COM (0xFE) segments where script payloads hide.
            if ($marker === 0xFE || ($marker >= 0xE0 && $marker <= 0xEF)) {
                $targets[sprintf('jpeg_0x%02X_%d', $marker, $segIndex)] = $payload;
                $segIndex++;
            }
        }

        $eoiPos = strrpos($bytes, "\xFF\xD9");
        if ($eoiPos !== false && $eoiPos + 2 < $length) {
            $targets['trailing_eof'] = substr($bytes, $eoiPos + 2);
        }

        return $targets;
    }

    /**
     * Parse WebP RIFF chunks, skipping VP8/VP8L compressed pixel chunks and returning metadata/trailing bytes.
     *
     * @return array<string, string>
     */
    private function extractWebpMetadataTargets(string $bytes): array
    {
        $targets = [];
        $length = strlen($bytes);

        if ($length < 12) {
            return $targets;
        }

        $unpackedRiff = unpack('Vsize', substr($bytes, 4, 4));
        $declaredEnd = 8 + (int) ($unpackedRiff['size'] ?? 0);
        $offset = 12;
        $chunkIndex = 0;

        while ($offset + 8 <= min($length, $declaredEnd)) {
            $chunkType = substr($bytes, $offset, 4);
            $unpackedLen = unpack('Vlen', substr($bytes, $offset + 4, 4));
            $chunkLen = (int) ($unpackedLen['len'] ?? -1);
            $dataStart = $offset + 8;

            if ($chunkLen < 0 || $dataStart + $chunkLen > $length) {
                break;
            }

            if (! in_array($chunkType, ['VP8 ', 'VP8L', 'VP8X', 'ALPH', 'ICCP', 'ANIM', 'ANMF'], true)) {
                $targets["webp_{$chunkType}_{$chunkIndex}"] = substr($bytes, $dataStart, $chunkLen);
                $chunkIndex++;
            }

            $offset = $dataStart + $chunkLen + ($chunkLen % 2);
        }

        if ($declaredEnd > 12 && $declaredEnd < $length) {
            $targets['trailing_eof'] = substr($bytes, $declaredEnd);
        }

        return $targets;
    }

    /**
     * Decode and re-encode an image via PHP GD to destroy hidden metadata and trailing payloads.
     */
    private function reencodeCleanImage(string $rawBytes, string $mime): string
    {
        $image = @imagecreatefromstring($rawBytes);

        if ($image === false) {
            throw new InvalidArgumentException('Berkas gambar rusak atau tidak dapat diproses ulang dengan aman.');
        }

        ob_start();

        try {
            $encoded = match ($mime) {
                'image/png' => (static function ($gd): bool {
                    imagealphablending($gd, false);
                    imagesavealpha($gd, true);

                    return imagepng($gd, null, 6);
                })($image),
                'image/webp' => (static function ($gd): bool {
                    imagealphablending($gd, false);
                    imagesavealpha($gd, true);

                    return imagewebp($gd, null, 85);
                })($image),
                'image/jpeg' => imagejpeg($image, null, 88),
                default => false,
            };

            $output = ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            imagedestroy($image);

            throw $exception;
        }

        imagedestroy($image);

        if (! $encoded || ! is_string($output) || $output === '') {
            throw new InvalidArgumentException('Gagal memproses ulang berkas gambar dengan aman.');
        }

        return $output;
    }

    /**
     * Safely resolve a validated private raster image within its expected directory.
     *
     * @return array{path: string, mime: string, last_modified: int, etag: string}|null
     */
    private function resolveStoredImage(string $directory, string $filename, string $pattern): ?array
    {
        if (preg_match($pattern, $filename) !== 1) {
            return null;
        }

        $relativePath = $directory.'/'.$filename;
        $disk = Storage::disk(Article::STORAGE_DISK);

        if (! $disk->exists($relativePath)) {
            return null;
        }

        $baseDir = realpath($disk->path($directory));
        $fullPath = realpath($disk->path($relativePath));

        if ($baseDir === false || $fullPath === false || ! str_starts_with($fullPath, $baseDir.DIRECTORY_SEPARATOR)) {
            return null;
        }

        $extension = Str::lower(pathinfo($filename, PATHINFO_EXTENSION));
        $mime = self::EXTENSION_TO_MIME[$extension] ?? null;

        if ($mime === null) {
            return null;
        }

        $lastModified = (int) $disk->lastModified($relativePath);

        return [
            'path' => $fullPath,
            'mime' => $mime,
            'last_modified' => $lastModified,
            'etag' => sha1($relativePath.'|'.$lastModified),
        ];
    }

    /**
     * Apply unified filtering for publish requests and published-article requests (edit, unpublish, delete).
     *
     * @param  Builder<Article>  $query
     */
    private function applyRequestFilter(Builder $query, string $filter): void
    {
        match ($filter) {
            'publish' => $query->where('articles.status', ArticleStatus::PendingReview->value),
            'edit' => $query
                ->where('articles.status', ArticleStatus::Published->value)
                ->where('articles.edit_request_status', ArticleEditRequestStatus::Pending->value)
                ->where(function (Builder $sub): void {
                    $sub->where('articles.edit_request_type', ArticleRequestType::Edit->value)
                        ->orWhereNull('articles.edit_request_type');
                }),
            'unpublish' => $query
                ->where('articles.status', ArticleStatus::Published->value)
                ->where('articles.edit_request_status', ArticleEditRequestStatus::Pending->value)
                ->where('articles.edit_request_type', ArticleRequestType::Unpublish->value),
            'delete' => $query
                ->where('articles.status', ArticleStatus::Published->value)
                ->where('articles.edit_request_status', ArticleEditRequestStatus::Pending->value)
                ->where('articles.edit_request_type', ArticleRequestType::Delete->value),
            'any_pending' => $query->where(function (Builder $sub): void {
                $sub->where('articles.status', ArticleStatus::PendingReview->value)
                    ->orWhere(function (Builder $inner): void {
                        $inner->where('articles.status', ArticleStatus::Published->value)
                            ->where('articles.edit_request_status', ArticleEditRequestStatus::Pending->value);
                    });
            }),
            'pending' => $query
                ->where('articles.status', ArticleStatus::Published->value)
                ->where('articles.edit_request_status', ArticleEditRequestStatus::Pending->value),
            'approved', 'rejected' => $query->where('articles.edit_request_status', $filter),
            default => null,
        };
    }

    /**
     * Restrict an article query to records owned by the actor unless they hold articles.view_all.
     *
     * @param  Builder<Article>  $query
     * @return Builder<Article>
     */
    private function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        if (Gate::forUser($actor)->allows('viewAll', Article::class)) {
            return $query;
        }

        return $query->where('articles.author_id', $actor->id);
    }

    /**
     * Apply whitelisted 3-state column sorting with deterministic tie-breakers.
     *
     * @param  Builder<Article>  $query
     */
    private function applySorting(Builder $query, string $sortBy, string $sortDir): void
    {
        $direction = Str::lower(trim($sortDir));

        if (! in_array($direction, ['asc', 'desc'], true)) {
            $query->orderByDesc('articles.created_at')->orderByDesc('articles.id');

            return;
        }

        match (Str::lower(trim($sortBy))) {
            'title' => $query->orderBy('articles.title', $direction)->orderBy('articles.id', $direction),
            'status' => $query->orderBy('articles.status', $direction)->orderByDesc('articles.created_at')->orderByDesc('articles.id'),
            'author' => $query->orderBy(
                User::query()
                    ->select('name')
                    ->whereColumn('users.id', 'articles.author_id')
                    ->limit(1),
                $direction,
            )->orderByDesc('articles.id'),
            'reading_time_minutes' => $query->orderBy('articles.reading_time_minutes', $direction)->orderByDesc('articles.id'),
            'views_count' => $query->orderBy('articles.views_count', $direction)->orderByDesc('articles.id'),
            'is_featured' => $query->orderBy('articles.is_featured', $direction)->orderByDesc('articles.created_at'),
            'created_at' => $query->orderBy('articles.created_at', $direction)->orderBy('articles.id', $direction),
            default => $query->orderByDesc('articles.created_at')->orderByDesc('articles.id'),
        };
    }

    /**
     * Trim a scalar value and convert empty strings to null.
     */
    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }
}
