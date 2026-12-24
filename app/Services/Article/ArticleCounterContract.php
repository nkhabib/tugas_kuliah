<?php

namespace App\Services\Article;

use App\Models\ArticleCounter;
use App\Models\ArticleGlobalCounter;
use Illuminate\Container\Attributes\Bind;

#[Bind(ArticleCounterServices::class)]
interface ArticleCounterContract
{
    /**
     * Read the dedicated global counter row across all articles (zeroed instance if not yet created).
     */
    public function global(): ArticleGlobalCounter;

    /**
     * Read the per-author counter row from article_counters (zeroed instance if not yet created).
     */
    public function forAuthor(int $authorId): ArticleCounter;

    /**
     * Apply signed integer deltas atomically to the dedicated global counter table.
     *
     * @param  array<string, int>  $deltas
     */
    public function applyGlobalDelta(array $deltas): void;

    /**
     * Apply signed integer deltas atomically to a specific author counter row.
     *
     * @param  array<string, int>  $deltas
     */
    public function applyAuthorDelta(int $authorId, array $deltas): void;

    /**
     * Rebuild article_global_counters and all per-author rows in article_counters from the articles table.
     *
     * @return int Total number of author counter rows written.
     */
    public function recalculateAll(): int;
}
