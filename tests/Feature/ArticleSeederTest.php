<?php

namespace Tests\Feature;

use App\Enums\ArticleEditRequestStatus;
use App\Enums\ArticleRequestType;
use App\Enums\ArticleStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\User;
use Database\Seeders\ArticleSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ArticleSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_seeder_creates_1000_indonesian_articles_without_images_and_covers_all_states(): void
    {
        $this->seed(RolePermissionSeeder::class);

        // Pre-create nur.m.khabib@outlook.com as Admin to verify seeder does NOT demote existing roles.
        $existingUser = User::factory()->admin()->create([
            'name' => 'Khabib',
            'email' => 'nur.m.khabib@outlook.com',
        ]);

        Activity::query()->delete();

        $this->seed(ArticleSeeder::class);

        $this->assertTrue($existingUser->fresh()->hasRole(UserRole::Admin));
        $this->assertSame(1000, Article::withTrashed()->count());

        // Zero images stored or referenced
        $this->assertSame(0, Article::withTrashed()->whereNotNull('featured_image_path')->count());
        $this->assertSame(0, Article::withTrashed()->where('content', 'like', '%![%')->count());

        // All articles belong only to the two target creator emails
        $allowedAuthorIds = User::query()
            ->whereIn('email', ['nur.m.khabib@outlook.com', 'creator@example.com'])
            ->pluck('id')
            ->all();

        $this->assertSame(
            0,
            Article::withTrashed()->whereNotIn('author_id', $allowedAuthorIds)->count(),
        );

        // All requested workflow states exist
        $this->assertSame(220, Article::query()->where('status', ArticleStatus::Draft)->whereNull('edit_request_status')->count());
        $this->assertSame(40, Article::query()->where('status', ArticleStatus::Draft)->where('edit_request_status', ArticleEditRequestStatus::Approved)->where('edit_request_type', ArticleRequestType::Edit)->count());
        $this->assertSame(30, Article::query()->where('status', ArticleStatus::Draft)->where('edit_request_status', ArticleEditRequestStatus::Approved)->where('edit_request_type', ArticleRequestType::Unpublish)->count());
        $this->assertSame(120, Article::query()->where('status', ArticleStatus::PendingReview)->count());
        $this->assertSame(280, Article::query()->where('status', ArticleStatus::Published)->whereNull('edit_request_status')->count());
        $this->assertSame(70, Article::query()->where('status', ArticleStatus::Published)->where('edit_request_status', ArticleEditRequestStatus::Pending)->where('edit_request_type', ArticleRequestType::Edit)->count());
        $this->assertSame(50, Article::query()->where('status', ArticleStatus::Published)->where('edit_request_status', ArticleEditRequestStatus::Pending)->where('edit_request_type', ArticleRequestType::Unpublish)->count());
        $this->assertSame(40, Article::query()->where('status', ArticleStatus::Published)->where('edit_request_status', ArticleEditRequestStatus::Pending)->where('edit_request_type', ArticleRequestType::Delete)->count());
        $this->assertSame(50, Article::query()->where('status', ArticleStatus::Published)->where('edit_request_status', ArticleEditRequestStatus::Rejected)->count());
        $this->assertSame(30, Article::query()->where('status', ArticleStatus::Archived)->count());
        $this->assertSame(20, Article::query()->where('status', ArticleStatus::Scheduled)->count());
        $this->assertSame(50, Article::onlyTrashed()->count());
        $this->assertSame(25, Article::onlyTrashed()->where('status', ArticleStatus::Draft)->count());
        $this->assertSame(25, Article::onlyTrashed()->where('status', ArticleStatus::Published)->count());

        // Categories attached and activity log stays clean
        $this->assertSame(0, Article::withTrashed()->doesntHave('categories')->count());
        $this->assertSame(0, Activity::query()->where('log_name', 'articles')->count());
    }
}
