<?php

namespace App\Services\Article;

use App\Enums\ArticleEditRequestStatus;
use App\Enums\ArticleRequestType;
use App\Enums\ArticleStatus;
use App\Models\ArticleCounter;
use App\Models\ArticleGlobalCounter;
use Illuminate\Support\Facades\DB;

class ArticleCounterServices implements ArticleCounterContract
{
    /**
     * {@inheritDoc}
     */
    public function global(): ArticleGlobalCounter
    {
        $counter = ArticleGlobalCounter::query()->find(ArticleGlobalCounter::SINGLETON_ID);

        if ($counter !== null) {
            return $counter;
        }

        return new ArticleGlobalCounter([
            ...$this->zeroCounters(),
            'id' => ArticleGlobalCounter::SINGLETON_ID,
        ]);
    }

    /**
     * {@inheritDoc}
     */
    public function forAuthor(int $authorId): ArticleCounter
    {
        $scopeKey = ArticleCounter::authorScope($authorId);
        $counter = ArticleCounter::query()
            ->where('scope_key', $scopeKey)
            ->first();

        if ($counter !== null) {
            return $counter;
        }

        return new ArticleCounter([
            ...$this->zeroCounters(),
            'author_id' => $authorId,
            'scope_key' => $scopeKey,
        ]);
    }

    /**
     * {@inheritDoc}
     */
    public function applyGlobalDelta(array $deltas): void
    {
        $nonZero = array_filter($deltas, static fn (int $delta): bool => $delta !== 0);

        if ($nonZero === []) {
            return;
        }

        DB::transaction(function () use ($nonZero): void {
            $counter = ArticleGlobalCounter::query()
                ->where('id', ArticleGlobalCounter::SINGLETON_ID)
                ->lockForUpdate()
                ->first();

            if ($counter === null) {
                ArticleGlobalCounter::query()->create([
                    ...$this->initializedAttributes($nonZero),
                    'id' => ArticleGlobalCounter::SINGLETON_ID,
                ]);

                return;
            }

            $this->mutateCounter($counter, $nonZero);
        });
    }

    /**
     * {@inheritDoc}
     */
    public function applyAuthorDelta(int $authorId, array $deltas): void
    {
        $nonZero = array_filter($deltas, static fn (int $delta): bool => $delta !== 0);

        if ($nonZero === []) {
            return;
        }

        $scopeKey = ArticleCounter::authorScope($authorId);

        DB::transaction(function () use ($authorId, $scopeKey, $nonZero): void {
            $counter = ArticleCounter::query()
                ->where('scope_key', $scopeKey)
                ->lockForUpdate()
                ->first();

            if ($counter === null) {
                ArticleCounter::query()->create([
                    ...$this->initializedAttributes($nonZero),
                    'author_id' => $authorId,
                    'scope_key' => $scopeKey,
                ]);

                return;
            }

            $this->mutateCounter($counter, $nonZero);
        });
    }

    /**
     * {@inheritDoc}
     */
    public function recalculateAll(): int
    {
        $zero = $this->zeroCounters();
        $global = $zero;
        $byAuthor = [];

        DB::table('articles')
            ->select([
                'author_id',
                'status',
                'is_featured',
                'edit_request_status',
                'edit_request_type',
                'deleted_at',
            ])
            ->orderBy('id')
            ->chunk(500, function ($rows) use (&$global, &$byAuthor, $zero): void {
                foreach ($rows as $row) {
                    $contributions = self::contributionsForAttributes([
                        'status' => $row->status,
                        'is_featured' => (bool) $row->is_featured,
                        'edit_request_status' => $row->edit_request_status,
                        'edit_request_type' => $row->edit_request_type,
                        'is_trashed' => $row->deleted_at !== null,
                    ]);

                    foreach ($contributions as $column => $value) {
                        $global[$column] += $value;
                    }

                    if ($row->author_id !== null) {
                        $authorId = (int) $row->author_id;
                        if (! isset($byAuthor[$authorId])) {
                            $byAuthor[$authorId] = $zero;
                        }

                        foreach ($contributions as $column => $value) {
                            $byAuthor[$authorId][$column] += $value;
                        }
                    }
                }
            });

        $now = now();
        $authorRows = [];

        foreach ($byAuthor as $authorId => $counters) {
            $authorRows[] = [
                ...$counters,
                'author_id' => $authorId,
                'scope_key' => ArticleCounter::authorScope($authorId),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($global, $authorRows, $now): void {
            DB::table('article_global_counters')->delete();
            DB::table('article_global_counters')->insert([
                ...$global,
                'id' => ArticleGlobalCounter::SINGLETON_ID,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('article_counters')->delete();
            foreach (array_chunk($authorRows, 200) as $chunk) {
                DB::table('article_counters')->insert($chunk);
            }
        });

        return count($authorRows);
    }

    /**
     * Compute counter contributions (+1 flags) for a single article state snapshot.
     *
     * @param  array{
     *     status: mixed,
     *     is_featured: bool,
     *     edit_request_status: mixed,
     *     edit_request_type: mixed,
     *     is_trashed: bool,
     * }  $state
     * @return array<string, int>
     */
    public static function contributionsForAttributes(array $state): array
    {
        if ($state['is_trashed']) {
            return ['trashed_count' => 1];
        }

        $status = $state['status'] instanceof ArticleStatus
            ? $state['status']->value
            : (string) ($state['status'] ?? '');

        $contributions = ['total_count' => 1];

        match ($status) {
            ArticleStatus::Draft->value => $contributions['draft_count'] = 1,
            ArticleStatus::PendingReview->value => $contributions['pending_review_count'] = 1,
            ArticleStatus::Scheduled->value => $contributions['scheduled_count'] = 1,
            ArticleStatus::Published->value => $contributions['published_count'] = 1,
            ArticleStatus::Archived->value => $contributions['archived_count'] = 1,
            default => null,
        };

        if ($state['is_featured']) {
            $contributions['featured_count'] = 1;
        }

        $editRequestStatus = $state['edit_request_status'] instanceof ArticleEditRequestStatus
            ? $state['edit_request_status']->value
            : ($state['edit_request_status'] !== null ? (string) $state['edit_request_status'] : null);

        if ($status === ArticleStatus::Published->value && $editRequestStatus === ArticleEditRequestStatus::Pending->value) {
            $editRequestType = $state['edit_request_type'] instanceof ArticleRequestType
                ? $state['edit_request_type']->value
                : ($state['edit_request_type'] !== null ? (string) $state['edit_request_type'] : ArticleRequestType::Edit->value);

            match ($editRequestType) {
                ArticleRequestType::Unpublish->value => $contributions['pending_unpublish_count'] = 1,
                ArticleRequestType::Delete->value => $contributions['pending_delete_count'] = 1,
                default => $contributions['pending_edit_count'] = 1,
            };
        }

        return $contributions;
    }

    /**
     * Build a clamped initial attribute map from signed deltas for a brand new counter row.
     *
     * @param  array<string, int>  $deltas
     * @return array<string, int>
     */
    private function initializedAttributes(array $deltas): array
    {
        $attributes = $this->zeroCounters();

        foreach ($deltas as $column => $delta) {
            if (array_key_exists($column, $attributes)) {
                $attributes[$column] = max(0, $delta);
            }
        }

        return $attributes;
    }

    /**
     * Apply clamped deltas and persist an existing locked counter model.
     *
     * @param  array<string, int>  $deltas
     */
    private function mutateCounter(ArticleCounter|ArticleGlobalCounter $counter, array $deltas): void
    {
        foreach ($deltas as $column => $delta) {
            if (in_array($column, ArticleCounter::COUNTER_COLUMNS, true)) {
                $counter->{$column} = max(0, ((int) $counter->{$column}) + $delta);
            }
        }

        $counter->save();
    }

    /**
     * Return a zero-initialized map of all tracked counter columns.
     *
     * @return array<string, int>
     */
    private function zeroCounters(): array
    {
        return array_fill_keys(ArticleCounter::COUNTER_COLUMNS, 0);
    }
}
