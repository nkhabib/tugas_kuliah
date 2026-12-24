<?php

namespace App\Observers;

use App\Models\Article;
use App\Services\Article\ArticleCounterContract;
use App\Services\Article\ArticleCounterServices;

class ArticleObserver
{
    /** @var list<string> */
    private const TRACKED_COLUMNS = [
        'author_id',
        'status',
        'is_featured',
        'edit_request_status',
        'edit_request_type',
        'deleted_at',
    ];

    public function __construct(
        private readonly ArticleCounterContract $counters,
    ) {}

    /**
     * Increment global and per-author counters when a new article is inserted.
     */
    public function created(Article $article): void
    {
        $newState = $this->currentContributions($article, $article->trashed());
        $authorId = $article->author_id !== null ? (int) $article->author_id : null;

        $this->counters->applyGlobalDelta($newState);

        if ($authorId !== null) {
            $this->counters->applyAuthorDelta($authorId, $newState);
        }
    }

    /**
     * Apply minimal counter deltas when tracked fields change.
     * Note: SoftDeletes::restore() persists via save(), so restoring is handled once here
     * rather than in a separate restored() listener to avoid double counting.
     */
    public function updated(Article $article): void
    {
        if (! $article->wasChanged(self::TRACKED_COLUMNS)) {
            return;
        }

        $oldAuthorId = $article->getOriginal('author_id') !== null ? (int) $article->getOriginal('author_id') : null;
        $newAuthorId = $article->author_id !== null ? (int) $article->author_id : null;

        $oldContributions = $this->originalContributions($article);
        $newContributions = $this->currentContributions($article, $article->trashed());

        $globalDelta = $this->diffContributions($oldContributions, $newContributions);
        $this->counters->applyGlobalDelta($globalDelta);

        if ($oldAuthorId === $newAuthorId) {
            if ($newAuthorId !== null) {
                $this->counters->applyAuthorDelta($newAuthorId, $globalDelta);
            }

            return;
        }

        if ($oldAuthorId !== null) {
            $this->counters->applyAuthorDelta(
                $oldAuthorId,
                $this->negateContributions($oldContributions),
            );
        }

        if ($newAuthorId !== null) {
            $this->counters->applyAuthorDelta($newAuthorId, $newContributions);
        }
    }

    /**
     * Move an article's contribution from active stats to trashed_count on soft delete.
     */
    public function deleted(Article $article): void
    {
        if ($article->isForceDeleting()) {
            return;
        }

        $oldContributions = $this->originalContributions($article, forceActive: true);
        $delta = $this->diffContributions($oldContributions, ['trashed_count' => 1]);
        $authorId = $article->getOriginal('author_id') !== null ? (int) $article->getOriginal('author_id') : null;

        $this->counters->applyGlobalDelta($delta);

        if ($authorId !== null) {
            $this->counters->applyAuthorDelta($authorId, $delta);
        }
    }

    /**
     * Remove an article's contribution on permanent delete (either from trash or directly from active).
     */
    public function forceDeleted(Article $article): void
    {
        $wasTrashed = $article->getOriginal('deleted_at') !== null;
        $oldContributions = $wasTrashed
            ? ['trashed_count' => 1]
            : $this->originalContributions($article, forceActive: true);

        $delta = $this->negateContributions($oldContributions);
        $authorId = $article->getOriginal('author_id') !== null ? (int) $article->getOriginal('author_id') : null;

        $this->counters->applyGlobalDelta($delta);

        if ($authorId !== null) {
            $this->counters->applyAuthorDelta($authorId, $delta);
        }
    }

    /**
     * @return array<string, int>
     */
    private function currentContributions(Article $article, bool $isTrashed): array
    {
        return ArticleCounterServices::contributionsForAttributes([
            'status' => $article->status,
            'is_featured' => (bool) $article->is_featured,
            'edit_request_status' => $article->edit_request_status,
            'edit_request_type' => $article->edit_request_type,
            'is_trashed' => $isTrashed,
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function originalContributions(Article $article, bool $forceActive = false): array
    {
        return ArticleCounterServices::contributionsForAttributes([
            'status' => $article->getOriginal('status'),
            'is_featured' => (bool) $article->getOriginal('is_featured'),
            'edit_request_status' => $article->getOriginal('edit_request_status'),
            'edit_request_type' => $article->getOriginal('edit_request_type'),
            'is_trashed' => $forceActive ? false : $article->getOriginal('deleted_at') !== null,
        ]);
    }

    /**
     * @param  array<string, int>  $old
     * @param  array<string, int>  $new
     * @return array<string, int>
     */
    private function diffContributions(array $old, array $new): array
    {
        $delta = [];

        foreach ($old as $column => $value) {
            $delta[$column] = ($delta[$column] ?? 0) - $value;
        }

        foreach ($new as $column => $value) {
            $delta[$column] = ($delta[$column] ?? 0) + $value;
        }

        return array_filter($delta, static fn (int $value): bool => $value !== 0);
    }

    /**
     * @param  array<string, int>  $contributions
     * @return array<string, int>
     */
    private function negateContributions(array $contributions): array
    {
        return array_map(static fn (int $value): int => -$value, $contributions);
    }
}
