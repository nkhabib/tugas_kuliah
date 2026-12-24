<?php

namespace App\Models;

use App\Models\Concerns\HasArticleCounterAttributes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'author_id',
    'scope_key',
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
])]
class ArticleCounter extends Model
{
    use HasArticleCounterAttributes;

    /**
     * Build the deterministic unique scope key for a specific author.
     */
    public static function authorScope(int $authorId): string
    {
        return 'author:'.$authorId;
    }

    /**
     * Get the author owning this counter row.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'author_id' => 'integer',
            'total_count' => 'integer',
            'draft_count' => 'integer',
            'pending_review_count' => 'integer',
            'scheduled_count' => 'integer',
            'published_count' => 'integer',
            'archived_count' => 'integer',
            'featured_count' => 'integer',
            'trashed_count' => 'integer',
            'pending_edit_count' => 'integer',
            'pending_unpublish_count' => 'integer',
            'pending_delete_count' => 'integer',
        ];
    }
}
