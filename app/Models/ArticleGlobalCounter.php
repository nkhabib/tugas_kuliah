<?php

namespace App\Models;

use App\Models\Concerns\HasArticleCounterAttributes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'id',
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
class ArticleGlobalCounter extends Model
{
    use HasArticleCounterAttributes;

    public const SINGLETON_ID = 1;

    public $incrementing = false;

    protected $table = 'article_global_counters';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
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
