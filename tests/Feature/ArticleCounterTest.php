<?php

namespace Tests\Feature;

use App\Enums\ArticleEditRequestStatus;
use App\Enums\ArticleRequestType;
use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\ArticleCounter;
use App\Models\ArticleGlobalCounter;
use App\Models\User;
use App\Services\Article\ArticleContract;
use App\Services\Article\ArticleCounterContract;
use Database\Seeders\ArticleSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ArticleCounterTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_counters_return_zero_without_scanning_articles(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->creator()->create();

        $service = app(ArticleContract::class);

        DB::enableQueryLog();
        $stats = $service->getOverviewStatsForActor($admin);
        $reviewStats = $service->getReviewQueueStats($admin);
        $badgeCount = $service->countPendingReviewQueue($admin);
        $creatorStats = $service->getOverviewStatsForActor($creator);
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertSame(0, $stats['total_count']);
        $this->assertSame(0, $reviewStats['total_count']);
        $this->assertSame(0, $badgeCount);
        $this->assertSame(0, $creatorStats['total_count']);

        // None of the stats calls may scan the articles table.
        $this->assertSame(
            0,
            $queries->filter(static fn (string $sql): bool => str_contains($sql, 'from "articles"') || str_contains($sql, 'from `articles`'))->count(),
        );
    }

    public function test_observer_keeps_global_and_author_counters_synced_across_full_lifecycle(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $creatorA = User::factory()->creator()->create();
        $creatorB = User::factory()->creator()->create();
        $counters = app(ArticleCounterContract::class);

        // 1. Create active articles in different statuses + featured + factory trashed
        $draft = Article::factory()->for($creatorA, 'author')->create([
            'status' => ArticleStatus::Draft,
            'is_featured' => false,
        ]);
        $pending = Article::factory()->for($creatorA, 'author')->create([
            'status' => ArticleStatus::PendingReview,
            'is_featured' => true,
        ]);
        $published = Article::factory()->for($creatorB, 'author')->published()->featured()->create();
        $scheduled = Article::factory()->for($creatorB, 'author')->create([
            'status' => ArticleStatus::Scheduled,
            'published_at' => now()->addDays(3),
        ]);
        $archived = Article::factory()->for($creatorB, 'author')->create([
            'status' => ArticleStatus::Archived,
        ]);
        $factoryTrashed = Article::factory()->for($creatorA, 'author')->trashed()->create();

        $global = $counters->global();
        $this->assertSame(5, $global->total_count);
        $this->assertSame(1, $global->draft_count);
        $this->assertSame(1, $global->pending_review_count);
        $this->assertSame(1, $global->published_count);
        $this->assertSame(1, $global->scheduled_count);
        $this->assertSame(1, $global->archived_count);
        $this->assertSame(2, $global->featured_count);
        $this->assertSame(1, $global->trashed_count);

        $authorA = $counters->forAuthor($creatorA->id);
        $this->assertSame(2, $authorA->total_count);
        $this->assertSame(1, $authorA->draft_count);
        $this->assertSame(1, $authorA->pending_review_count);
        $this->assertSame(1, $authorA->featured_count);
        $this->assertSame(1, $authorA->trashed_count);

        // 2. Request edit -> unpublish -> delete -> clear on published article
        $published->forceFill([
            'edit_request_status' => ArticleEditRequestStatus::Pending,
            'edit_request_type' => ArticleRequestType::Edit,
        ])->save();
        $this->assertSame(1, $counters->global()->pending_edit_count);
        $this->assertSame(1, $counters->forAuthor($creatorB->id)->pending_edit_count);

        $published->forceFill(['edit_request_type' => ArticleRequestType::Unpublish])->save();
        $this->assertSame(0, $counters->global()->pending_edit_count);
        $this->assertSame(1, $counters->global()->pending_unpublish_count);

        $published->forceFill(['edit_request_type' => ArticleRequestType::Delete])->save();
        $this->assertSame(0, $counters->global()->pending_unpublish_count);
        $this->assertSame(1, $counters->global()->pending_delete_count);

        // 3. Reassign author from A -> B
        $draft->forceFill(['author_id' => $creatorB->id])->save();
        $this->assertSame(1, $counters->forAuthor($creatorA->id)->total_count);
        $this->assertSame(0, $counters->forAuthor($creatorA->id)->draft_count);
        $this->assertSame(4, $counters->forAuthor($creatorB->id)->total_count);
        $this->assertSame(1, $counters->forAuthor($creatorB->id)->draft_count);

        // 4. Soft delete -> restore (must NOT double count!) -> force delete
        $pending->delete();
        $this->assertSame(4, $counters->global()->total_count);
        $this->assertSame(0, $counters->global()->pending_review_count);
        $this->assertSame(1, $counters->global()->featured_count);
        $this->assertSame(2, $counters->global()->trashed_count);

        $pending->refresh()->restore();
        $this->assertSame(5, $counters->global()->total_count);
        $this->assertSame(1, $counters->global()->pending_review_count);
        $this->assertSame(2, $counters->global()->featured_count);
        $this->assertSame(1, $counters->global()->trashed_count);

        $factoryTrashed->forceDelete();
        $this->assertSame(0, $counters->global()->trashed_count);
        $this->assertSame(0, $counters->forAuthor($creatorA->id)->trashed_count);

        // Direct force delete on an active article decrements active counters cleanly
        $scheduled->forceDelete();
        $this->assertSame(4, $counters->global()->total_count);
        $this->assertSame(0, $counters->global()->scheduled_count);

        // 5. Deleting a user cascades away their author counter row while keeping global row in article_global_counters intact
        $creatorA->delete();
        $this->assertDatabaseMissing('article_counters', ['scope_key' => ArticleCounter::authorScope($creatorA->id)]);
        $this->assertDatabaseMissing('article_counters', ['scope_key' => 'global']);
        $this->assertDatabaseHas('article_global_counters', ['id' => ArticleGlobalCounter::SINGLETON_ID]);

        // Sanity check remaining archived row stays counted
        $this->assertSame(1, $archived->fresh() !== null ? $counters->global()->archived_count : 0);
    }

    public function test_seeder_and_recount_command_match_actual_table_counts_exactly(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(ArticleSeeder::class);

        $counters = app(ArticleCounterContract::class);
        $global = $counters->global();

        $this->assertSame(950, $global->total_count);
        $this->assertSame(290, $global->draft_count);
        $this->assertSame(120, $global->pending_review_count);
        $this->assertSame(490, $global->published_count);
        $this->assertSame(30, $global->archived_count);
        $this->assertSame(20, $global->scheduled_count);
        $this->assertSame(50, $global->trashed_count);
        $this->assertSame(70, $global->pending_edit_count);
        $this->assertSame(50, $global->pending_unpublish_count);
        $this->assertSame(40, $global->pending_delete_count);
        $this->assertSame(280, $global->pendingRequestsTotal());

        // Corrupt both tables intentionally, then verify artisan articles:recount restores exact values.
        DB::table('article_global_counters')->where('id', ArticleGlobalCounter::SINGLETON_ID)->update([
            'total_count' => 99999,
            'published_count' => 0,
            'pending_delete_count' => 777,
        ]);
        DB::table('article_counters')->update(['total_count' => 12345]);

        $this->artisan('articles:recount')->assertSuccessful();

        $rebuilt = $counters->global();
        $this->assertSame(950, $rebuilt->total_count);
        $this->assertSame(490, $rebuilt->published_count);
        $this->assertSame(40, $rebuilt->pending_delete_count);
        $this->assertSame(0, DB::table('article_counters')->whereNull('author_id')->count());
        $this->assertSame(2, DB::table('article_counters')->count());
    }
}
