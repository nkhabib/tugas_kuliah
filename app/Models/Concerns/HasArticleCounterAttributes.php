<?php

namespace App\Models\Concerns;

trait HasArticleCounterAttributes
{
    /** @var list<string> */
    public const COUNTER_COLUMNS = [
        'total_count',
        'draft_count',
        'pending_review_count',
        'scheduled_count',
        'published_count',
        'archived_count',
        'featured_count',
        'trashed_count',
        'pending_edit_count',
        'pending_unpublish_count',
        'pending_delete_count',
    ];

    /**
     * Total pending requests across publish, edit, unpublish, and delete.
     */
    public function pendingRequestsTotal(): int
    {
        return $this->pending_review_count
            + $this->pending_edit_count
            + $this->pending_unpublish_count
            + $this->pending_delete_count;
    }

    /**
     * Total pending requests on published articles only (edit, unpublish, delete).
     */
    public function pendingPublishedRequestsCount(): int
    {
        return $this->pending_edit_count
            + $this->pending_unpublish_count
            + $this->pending_delete_count;
    }
}
