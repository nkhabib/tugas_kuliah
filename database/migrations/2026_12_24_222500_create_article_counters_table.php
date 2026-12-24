<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('article_counters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('scope_key', 40)->unique();
            $table->unsignedInteger('total_count')->default(0);
            $table->unsignedInteger('draft_count')->default(0);
            $table->unsignedInteger('pending_review_count')->default(0);
            $table->unsignedInteger('scheduled_count')->default(0);
            $table->unsignedInteger('published_count')->default(0);
            $table->unsignedInteger('archived_count')->default(0);
            $table->unsignedInteger('featured_count')->default(0);
            $table->unsignedInteger('trashed_count')->default(0);
            $table->unsignedInteger('pending_edit_count')->default(0);
            $table->unsignedInteger('pending_unpublish_count')->default(0);
            $table->unsignedInteger('pending_delete_count')->default(0);
            $table->timestamps();
        });

        $this->backfillExistingArticles();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('article_counters');
    }

    /**
     * Populate initial counter rows from existing articles if the table already has data.
     */
    private function backfillExistingArticles(): void
    {
        if (! Schema::hasTable('articles')) {
            return;
        }

        $now = now();
        $zero = [
            'total_count' => 0,
            'draft_count' => 0,
            'pending_review_count' => 0,
            'scheduled_count' => 0,
            'published_count' => 0,
            'archived_count' => 0,
            'featured_count' => 0,
            'trashed_count' => 0,
            'pending_edit_count' => 0,
            'pending_unpublish_count' => 0,
            'pending_delete_count' => 0,
        ];

        $global = $zero;
        $byAuthor = [];

        $hasEditType = Schema::hasColumn('articles', 'edit_request_type');
        $hasEditStatus = Schema::hasColumn('articles', 'edit_request_status');

        $selectColumns = ['author_id', 'status', 'is_featured', 'deleted_at'];
        if ($hasEditStatus) {
            $selectColumns[] = 'edit_request_status';
        }
        if ($hasEditType) {
            $selectColumns[] = 'edit_request_type';
        }

        DB::table('articles')
            ->select($selectColumns)
            ->orderBy('id')
            ->chunk(500, function ($rows) use (&$global, &$byAuthor, $zero, $hasEditStatus, $hasEditType): void {
                foreach ($rows as $row) {
                    $delta = [];

                    if ($row->deleted_at !== null) {
                        $delta['trashed_count'] = 1;
                    } else {
                        $delta['total_count'] = 1;

                        match ($row->status) {
                            'draft' => $delta['draft_count'] = 1,
                            'pending_review' => $delta['pending_review_count'] = 1,
                            'scheduled' => $delta['scheduled_count'] = 1,
                            'published' => $delta['published_count'] = 1,
                            'archived' => $delta['archived_count'] = 1,
                            default => null,
                        };

                        if ((bool) $row->is_featured) {
                            $delta['featured_count'] = 1;
                        }

                        if ($hasEditStatus && $row->status === 'published' && $row->edit_request_status === 'pending') {
                            $reqType = $hasEditType ? ($row->edit_request_type ?? 'edit') : 'edit';
                            match ($reqType) {
                                'unpublish' => $delta['pending_unpublish_count'] = 1,
                                'delete' => $delta['pending_delete_count'] = 1,
                                default => $delta['pending_edit_count'] = 1,
                            };
                        }
                    }

                    foreach ($delta as $col => $val) {
                        $global[$col] += $val;
                    }

                    if ($row->author_id !== null) {
                        $authorId = (int) $row->author_id;
                        if (! isset($byAuthor[$authorId])) {
                            $byAuthor[$authorId] = $zero;
                        }

                        foreach ($delta as $col => $val) {
                            $byAuthor[$authorId][$col] += $val;
                        }
                    }
                }
            });

        $inserts = [[
            ...$global,
            'author_id' => null,
            'scope_key' => 'global',
            'created_at' => $now,
            'updated_at' => $now,
        ]];

        foreach ($byAuthor as $authorId => $counters) {
            $inserts[] = [
                ...$counters,
                'author_id' => $authorId,
                'scope_key' => 'author:'.$authorId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($inserts, 200) as $chunk) {
            DB::table('article_counters')->insert($chunk);
        }
    }
};
