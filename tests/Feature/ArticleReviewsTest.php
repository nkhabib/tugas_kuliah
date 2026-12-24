<?php

namespace Tests\Feature;

use App\Enums\ArticleEditRequestStatus;
use App\Enums\ArticleRequestType;
use App\Enums\ArticleStatus;
use App\Enums\UserPermission;
use App\Livewire\Admin\ActivityLogs;
use App\Livewire\Admin\Articles\Index as ArticleIndex;
use App\Livewire\Admin\Articles\Reviews as ArticleReviews;
use App\Models\Article;
use App\Models\User;
use App\Support\AdminNavigation;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ArticleReviewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_non_publishers_cannot_access_review_queue(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->get(route('admin.articles.reviews'))
            ->assertRedirect(route('admin.login'));

        $noRole = User::factory()->create();
        $editor = User::factory()->editor()->create();
        $creator = User::factory()->creator()->create();

        $this->actingAs($noRole)->get(route('admin.articles.reviews'))->assertForbidden();
        $this->actingAs($editor)->get(route('admin.articles.reviews'))->assertForbidden();
        $this->actingAs($creator)->get(route('admin.articles.reviews'))->assertForbidden();

        $this->actingAs($creator);
        Livewire::test(ArticleReviews::class)->assertForbidden();
    }

    public function test_sidebar_shows_live_pending_count_for_admin_and_hides_menu_for_creator_and_editor(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $editor = User::factory()->editor()->create();
        $creator = User::factory()->creator()->create();

        Article::factory()->for($creator, 'author')->create([
            'title' => 'Menunggu Publish',
            'status' => ArticleStatus::PendingReview,
        ]);
        Article::factory()->for($creator, 'author')->published()->create([
            'title' => 'Menunggu Edit',
            'edit_request_status' => ArticleEditRequestStatus::Pending,
            'edit_request_type' => ArticleRequestType::Edit,
            'edit_requested_by' => $creator->id,
            'edit_requested_at' => now(),
        ]);

        // Admin sees Review & Terbit with numeric badge "2"
        $adminEditorial = collect(AdminNavigation::sectionsFor($admin))
            ->firstWhere('heading', 'Editorial')['items'];
        $reviewItem = collect($adminEditorial)->firstWhere('label', 'Review & Terbit');

        $this->assertNotNull($reviewItem);
        $this->assertSame('admin.articles.reviews', $reviewItem['route']);
        $this->assertSame('2', $reviewItem['badge']);

        // Creator & Editor do NOT see Review & Terbit
        foreach ([$editor, $creator] as $user) {
            $editorial = collect(AdminNavigation::sectionsFor($user))
                ->firstWhere('heading', 'Editorial')['items'];
            $this->assertNull(collect($editorial)->firstWhere('label', 'Review & Terbit'));
        }
    }

    public function test_review_queue_filters_sorts_and_handles_all_four_request_types(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $creator = User::factory()->creator()->create(['name' => 'Penulis Utama']);

        $draft = Article::factory()->for($creator, 'author')->create([
            'title' => 'Draft Biasa Tidak Antre',
            'status' => ArticleStatus::Draft,
        ]);
        $publishReq = Article::factory()->for($creator, 'author')->create([
            'title' => 'Alpha Pengajuan Publish',
            'status' => ArticleStatus::PendingReview,
        ]);
        $editReq = Article::factory()->for($creator, 'author')->published()->create([
            'title' => 'Beta Pengajuan Edit',
            'edit_request_status' => ArticleEditRequestStatus::Pending,
            'edit_request_type' => ArticleRequestType::Edit,
            'edit_request_reason' => 'Perbaiki ejaan judul.',
            'edit_requested_by' => $creator->id,
            'edit_requested_at' => now()->subMinutes(10),
        ]);
        $unpublishReq = Article::factory()->for($creator, 'author')->published()->create([
            'title' => 'Gamma Pengajuan Unpublish',
            'edit_request_status' => ArticleEditRequestStatus::Pending,
            'edit_request_type' => ArticleRequestType::Unpublish,
            'edit_request_reason' => 'Acara sudah selesai.',
            'edit_requested_by' => $creator->id,
            'edit_requested_at' => now()->subMinutes(5),
        ]);
        $deleteReq = Article::factory()->for($creator, 'author')->published()->create([
            'title' => 'Delta Pengajuan Hapus',
            'edit_request_status' => ArticleEditRequestStatus::Pending,
            'edit_request_type' => ArticleRequestType::Delete,
            'edit_request_reason' => 'Duplikat artikel lama.',
            'edit_requested_by' => $creator->id,
            'edit_requested_at' => now()->subMinute(),
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.articles.reviews'))
            ->assertOk()
            ->assertSee('Antrean Review &amp; Terbit', false)
            ->assertSee('Alpha Pengajuan Publish')
            ->assertSee('Beta Pengajuan Edit')
            ->assertSee('Gamma Pengajuan Unpublish')
            ->assertSee('Delta Pengajuan Hapus')
            ->assertDontSee('Draft Biasa Tidak Antre');

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());

        // Tab filtering & search & 3-state sort
        Livewire::test(ArticleReviews::class)
            ->call('setRequestTypeFilter', 'publish')
            ->assertSee('Alpha Pengajuan Publish')
            ->assertDontSee('Beta Pengajuan Edit')
            ->call('setRequestTypeFilter', 'edit')
            ->assertSee('Beta Pengajuan Edit')
            ->assertDontSee('Alpha Pengajuan Publish')
            ->call('setRequestTypeFilter', 'unpublish')
            ->assertSee('Gamma Pengajuan Unpublish')
            ->assertDontSee('Delta Pengajuan Hapus')
            ->call('setRequestTypeFilter', 'delete')
            ->assertSee('Delta Pengajuan Hapus')
            ->assertDontSee('Gamma Pengajuan Unpublish')
            ->call('resetFilters')
            ->set('search', 'Perbaiki ejaan')
            ->assertSee('Beta Pengajuan Edit')
            ->assertDontSee('Alpha Pengajuan Publish')
            ->call('resetFilters')
            ->call('sortByColumn', 'title')
            ->assertSet('sortDir', 'asc')
            ->assertSeeInOrder(['Alpha Pengajuan Publish', 'Beta Pengajuan Edit', 'Delta Pengajuan Hapus', 'Gamma Pengajuan Unpublish'])
            ->call('sortByColumn', 'title')
            ->assertSet('sortDir', 'desc')
            ->call('sortByColumn', 'title')
            ->assertSet('sortBy', '');

        // Actions in review queue: reject publish back to draft, approve edit, reject unpublish, approve delete
        Livewire::test(ArticleReviews::class)
            ->call('rejectPublishRequest', $publishReq->id)
            ->assertDispatched('swal-notify');

        $this->assertSame(ArticleStatus::Draft, $publishReq->fresh()->status);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'publish_rejected',
            'subject_id' => $publishReq->id,
        ]);

        Livewire::test(ArticleReviews::class)
            ->call('approveEditRequest', $editReq->id)
            ->assertDispatched('swal-notify');
        $this->assertSame(ArticleStatus::Draft, $editReq->fresh()->status);

        Livewire::test(ArticleReviews::class)
            ->call('openReviewEditRequestModal', $unpublishReq->id)
            ->set('reviewRejectionReason', 'Tetap tayang.')
            ->call('rejectEditRequest')
            ->assertDispatched('swal-notify');
        $this->assertSame(ArticleStatus::Published, $unpublishReq->fresh()->status);
        $this->assertSame(ArticleEditRequestStatus::Rejected, $unpublishReq->fresh()->edit_request_status);

        Livewire::test(ArticleReviews::class)
            ->call('approveEditRequest', $deleteReq->id)
            ->assertDispatched('swal-notify');
        $this->assertSoftDeleted('articles', ['id' => $deleteReq->id]);

        // Ensure draft was untouched
        $this->assertSame(ArticleStatus::Draft, $draft->fresh()->status);

        $this->assertSame('Pengajuan Publish Ditolak', (new ActivityLogs)->eventLabel('publish_rejected'));
    }

    public function test_berita_dan_artikel_request_filter_supports_all_request_types(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $creator = User::factory()->creator()->create();

        Article::factory()->for($creator, 'author')->create([
            'title' => 'Artikel Publish Req',
            'status' => ArticleStatus::PendingReview,
        ]);
        Article::factory()->for($creator, 'author')->published()->create([
            'title' => 'Artikel Edit Req',
            'edit_request_status' => ArticleEditRequestStatus::Pending,
            'edit_request_type' => ArticleRequestType::Edit,
        ]);
        Article::factory()->for($creator, 'author')->published()->create([
            'title' => 'Artikel Unpublish Req',
            'edit_request_status' => ArticleEditRequestStatus::Pending,
            'edit_request_type' => ArticleRequestType::Unpublish,
        ]);
        Article::factory()->for($creator, 'author')->published()->create([
            'title' => 'Artikel Delete Req',
            'edit_request_status' => ArticleEditRequestStatus::Pending,
            'edit_request_type' => ArticleRequestType::Delete,
        ]);
        Article::factory()->for($creator, 'author')->create([
            'title' => 'Artikel Draft Polos',
            'status' => ArticleStatus::Draft,
        ]);

        $this->actingAs($admin);

        Livewire::test(ArticleIndex::class)
            ->set('editRequestFilter', 'any_pending')
            ->assertSee('Artikel Publish Req')
            ->assertSee('Artikel Edit Req')
            ->assertSee('Artikel Unpublish Req')
            ->assertSee('Artikel Delete Req')
            ->assertDontSee('Artikel Draft Polos')
            ->set('editRequestFilter', 'publish')
            ->assertSee('Artikel Publish Req')
            ->assertDontSee('Artikel Edit Req')
            ->set('editRequestFilter', 'edit')
            ->assertSee('Artikel Edit Req')
            ->assertDontSee('Artikel Unpublish Req')
            ->set('editRequestFilter', 'unpublish')
            ->assertSee('Artikel Unpublish Req')
            ->assertDontSee('Artikel Delete Req')
            ->set('editRequestFilter', 'delete')
            ->assertSee('Artikel Delete Req')
            ->assertDontSee('Artikel Publish Req');
    }

    public function test_persistent_middleware_blocks_review_queue_after_publish_permission_revoked(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->givePermissionTo([
            UserPermission::ViewArticles->value,
            UserPermission::PublishArticles->value,
        ]);

        $this->actingAs($user);

        $component = Livewire::test(ArticleReviews::class);

        $user->revokePermissionTo(UserPermission::PublishArticles->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component->call('resetFilters')->assertForbidden();
    }
}
