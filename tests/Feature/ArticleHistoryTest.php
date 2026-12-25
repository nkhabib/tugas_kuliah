<?php

namespace Tests\Feature;

use App\Enums\ArticleRequestType;
use App\Enums\ArticleStatus;
use App\Livewire\Admin\Articles\Show as ArticleShow;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use App\Services\ActivityLog\ActivityLogContract;
use App\Services\Article\ArticleContract;
use App\Support\ActivityLogPresenter;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ArticleHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_permanent_actor_columns_and_lightweight_content_updated_history_work_end_to_end(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Bos Super']);
        $admin = User::factory()->admin()->create(['name' => 'Admin Redaksi']);
        $editor = User::factory()->editor()->create(['name' => 'Editor Bahasa']);
        $creator = User::factory()->creator()->create(['name' => 'Penulis Awal']);
        $category = Category::factory()->create(['name' => 'Teknologi', 'is_active' => true]);
        $service = app(ArticleContract::class);

        // 1. Creator creates article
        $this->actingAs($creator);
        $article = $service->create($creator, [
            'title' => 'Judul Riwayat Artikel',
            'content' => 'Paragraf pertama artikel untuk uji riwayat.',
            'category_ids' => [$category->id],
        ]);
        $this->assertNull($article->updated_by);
        $this->assertNull($article->published_by);
        $this->assertNull($article->deleted_by);

        // 2. Editor updates ONLY the body content (same word count so reading_time_minutes stays identical)
        $this->actingAs($editor);
        $article = $service->update($editor, $article, [
            'title' => 'Judul Riwayat Artikel',
            'content' => 'Paragraf pertama artikel telah direvisi editor.',
            'category_ids' => [$category->id],
        ]);
        $this->assertSame($editor->id, $article->updated_by);

        $contentLog = Activity::query()
            ->where('subject_id', $article->id)
            ->where('event', 'content_updated')
            ->first();
        $this->assertNotNull($contentLog);
        $this->assertSame($editor->id, $contentLog->causer_id);
        $this->assertArrayNotHasKey('content', $contentLog->attribute_changes?->toArray()['attributes'] ?? []);

        // 3. Creator requests publish -> Admin publishes -> published_by recorded
        $this->actingAs($creator);
        $article = $service->requestPublish($creator, $article);

        $this->actingAs($admin);
        $article = $service->publish($admin, $article);
        $this->assertSame($admin->id, $article->published_by);

        // 4. Creator requests delete -> Admin approves delete -> deleted_by recorded
        $this->actingAs($creator);
        $article = $service->requestEdit($creator, $article, 'Duplikat dengan versi baru.', ArticleRequestType::Delete);

        $this->actingAs($admin);
        $article = $service->approveEditRequest($admin, $article);
        $this->assertTrue($article->trashed());
        $this->assertSame($admin->id, $article->deleted_by);

        // 5. Timeline filters out redundant low-level status "updated" entries and formats cleanly in Indonesian
        $timeline = app(ActivityLogContract::class)->getTimelineForSubject($article, 20, 'all');
        $events = $timeline['items']->pluck('event')->all();
        $this->assertContains('created', $events);
        $this->assertContains('content_updated', $events);
        $this->assertContains('publish_requested', $events);
        $this->assertContains('published', $events);
        $this->assertContains('delete_requested', $events);
        $this->assertContains('delete_request_approved', $events);
        $this->assertNotContains('updated', $events);

        // 6. Super Admin sees permanent actors, timeline, and link to global activity logs
        $this->actingAs($superAdmin);
        $response = $this->get(route('admin.articles.show', ['article' => $article->id]))
            ->assertOk()
            ->assertSee('Riwayat Artikel')
            ->assertSee('Log Aktivitas Global')
            ->assertSee('Penulis Awal')
            ->assertSee('Editor Bahasa')
            ->assertSee('Admin Redaksi')
            ->assertSee('Diterbitkan oleh')
            ->assertSee('Dihapus oleh');
        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());

        // 7. Restore clears deleted_by cleanly
        $article = $service->restore($admin, $article);
        $this->assertFalse($article->trashed());
        $this->assertNull($article->deleted_by);

        // 8. Even if activity_log is wiped (>90-day retention cleanup), permanent actor columns remain intact
        Activity::query()->delete();
        $article->refresh();
        $this->assertSame($creator->id, $article->author_id);
        $this->assertSame($editor->id, $article->updated_by);
        $this->assertSame($admin->id, $article->published_by);
    }

    public function test_creator_can_view_own_article_history_without_ip_or_global_log_link_and_filters_work(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $creator = User::factory()->creator()->create(['name' => 'Creator Sendiri']);
        $otherCreator = User::factory()->creator()->create();
        $admin = User::factory()->admin()->create(['name' => 'Admin Peninjau']);

        $article = Article::factory()->for($creator, 'author')->create([
            'title' => 'Artikel Privat Creator',
            'status' => ArticleStatus::Draft,
        ]);

        // Seed more than 10 events to verify loadMoreHistory()
        for ($i = 1; $i <= 12; $i++) {
            activity('articles')
                ->performedOn($article)
                ->causedBy($admin)
                ->event('content_updated')
                ->withProperties(['ip_address' => '203.0.113.99', 'user_agent' => 'SecretBrowser/9.9'])
                ->log("Updated content iteration {$i}.");
        }

        // Creator viewing own article sees history without IP, User-Agent, or global log link
        $this->actingAs($creator);
        $show = Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->assertSee('Riwayat Artikel')
            ->assertSee('Admin Peninjau')
            ->assertSee('Edit Konten')
            ->assertSee('Muat Lebih Banyak')
            ->assertDontSee('203.0.113.99')
            ->assertDontSee('SecretBrowser/9.9')
            ->assertDontSee('Log Aktivitas Global')
            ->call('loadMoreHistory')
            ->assertSet('historyLimit', 20)
            ->call('setHistoryFilter', 'delete')
            ->assertSee('Belum ada riwayat aktivitas untuk filter ini.')
            ->call('setHistoryFilter', 'edit')
            ->assertSee('Edit Konten');

        $this->assertNotNull($show);

        // Other creator is blocked (403)
        $this->actingAs($otherCreator)
            ->get(route('admin.articles.show', ['article' => $article->id]))
            ->assertForbidden();

        // Presenter helper covers field & event summaries cleanly
        $sampleLog = Activity::query()->where('subject_id', $article->id)->where('event', 'content_updated')->firstOrFail();
        $this->assertSame('Memperbarui isi konten artikel.', ActivityLogPresenter::summarizeForArticle($sampleLog));
        $this->assertSame('Edit Konten', ActivityLogPresenter::eventLabel('content_updated'));
    }

    public function test_combined_content_and_metadata_update_logs_all_changed_fields_including_word_count(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create(['is_active' => true]);
        $service = app(ArticleContract::class);

        $article = $service->create($admin, [
            'title' => 'Judul Lama',
            'content' => 'Konten singkat awal.',
            'tags' => ['awal'],
            'is_featured' => false,
            'category_ids' => [$category->id],
        ]);

        // Cross reading-time boundary (>200 words) while also changing title, tags, and featured flag
        $longContent = implode(' ', array_fill(0, 220, 'kata'));
        $service->update($admin, $article, [
            'title' => 'Judul Baru Lengkap',
            'content' => $longContent,
            'tags' => ['baru', 'riset'],
            'is_featured' => true,
            'category_ids' => [$category->id],
        ]);

        $updateLog = Activity::query()
            ->where('subject_id', $article->id)
            ->where('event', 'updated')
            ->latest('id')
            ->firstOrFail();

        $attrs = $updateLog->attribute_changes?->toArray()['attributes'] ?? [];
        $this->assertArrayHasKey('title', $attrs);
        $this->assertArrayHasKey('reading_time_minutes', $attrs);
        $this->assertArrayHasKey('tags', $attrs);
        $this->assertArrayHasKey('is_featured', $attrs);
        $this->assertArrayHasKey('content_words', $attrs);
        $this->assertArrayNotHasKey('content', $attrs);

        $summary = ActivityLogPresenter::summarizeForArticle($updateLog);
        $this->assertStringContainsString('Judul ("Judul Lama" → "Judul Baru Lengkap")', $summary);
        $this->assertStringContainsString('Isi konten (3 → 220 kata)', $summary);
        $this->assertStringContainsString('Estimasi waktu baca (1 → 2 mnt)', $summary);
        $this->assertStringContainsString('Unggulan (Tidak → Ya)', $summary);
        $this->assertStringContainsString('Tag (#awal → #baru, #riset)', $summary);

        // Create and Edit forms include the visible saving loading indicator
        $this->actingAs($admin)
            ->get(route('admin.articles.create'))
            ->assertOk()
            ->assertSee('Menyimpan artikel...')
            ->assertSee('animate-spin', false);

        $this->actingAs($admin)
            ->get(route('admin.articles.edit', ['article' => $article->id]))
            ->assertOk()
            ->assertSee('Menyimpan artikel...')
            ->assertSee('animate-spin', false);
    }
}
