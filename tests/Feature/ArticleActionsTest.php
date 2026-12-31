<?php

namespace Tests\Feature;

use App\Enums\ArticleEditRequestStatus;
use App\Enums\ArticleRequestType;
use App\Enums\ArticleStatus;
use App\Enums\UserPermission;
use App\Livewire\Admin\ActivityLogs;
use App\Livewire\Admin\Articles\Edit as ArticleEdit;
use App\Livewire\Admin\Articles\Index as ArticleIndex;
use App\Livewire\Admin\Articles\Show as ArticleShow;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use App\Services\Article\ArticleContract;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ArticleActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_and_admin_can_publish_now_delete_and_restore_articles(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $superAdmin = User::factory()->superAdmin()->create();
        $creator = User::factory()->creator()->create();
        $article = Article::factory()->for($creator, 'author')->create([
            'title' => 'Artikel Siap Terbit',
            'status' => ArticleStatus::Draft,
        ]);

        $this->actingAs($superAdmin);

        // Publish Now from Index
        Livewire::test(ArticleIndex::class)
            ->assertSee('Publish Sekarang')
            ->assertDontSee('Ajukan Publish ke Admin')
            ->call('publishNow', $article->id)
            ->assertDispatched('swal-notify');

        $article->refresh();
        $this->assertSame(ArticleStatus::Published, $article->status);
        $this->assertNotNull($article->published_at);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'published',
            'subject_id' => $article->id,
        ]);

        // Soft delete from Show page
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->call('deleteArticle')
            ->assertDispatched('swal-notify');

        $this->assertSoftDeleted('articles', ['id' => $article->id]);

        // Restore from Index Trash view
        Livewire::test(ArticleIndex::class)
            ->set('trashFilter', 'only')
            ->assertSee('Artikel Siap Terbit')
            ->call('restoreArticle', $article->id)
            ->assertDispatched('swal-notify');

        $this->assertFalse($article->fresh()->trashed());
    }

    public function test_editor_can_request_publish_and_edit_but_cannot_publish_now_or_delete(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $editor = User::factory()->editor()->create();
        $creator = User::factory()->creator()->create();
        $article = Article::factory()->for($creator, 'author')->create([
            'title' => 'Artikel Editor Review',
            'status' => ArticleStatus::Draft,
        ]);

        $this->actingAs($editor);

        Livewire::test(ArticleIndex::class)
            ->assertSee('Ajukan Publish ke Admin')
            ->assertDontSee('Publish Sekarang')
            ->call('publishNow', $article->id)
            ->assertForbidden();

        Livewire::test(ArticleIndex::class)
            ->call('deleteArticle', $article->id)
            ->assertForbidden();

        Livewire::test(ArticleIndex::class)
            ->call('requestPublish', $article->id)
            ->assertDispatched('swal-notify');

        $this->assertSame(ArticleStatus::PendingReview, $article->fresh()->status);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'publish_requested',
            'subject_id' => $article->id,
        ]);

        // Admin can then publish the pending_review article directly
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->assertSee('Publish Sekarang')
            ->assertDontSee('data-confirm-title="Ajukan Publish?"', false)
            ->call('publishNow')
            ->assertDispatched('swal-notify');

        $this->assertSame(ArticleStatus::Published, $article->fresh()->status);
    }

    public function test_creator_can_edit_and_delete_own_article_but_not_others_or_publish(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $creatorA = User::factory()->creator()->create();
        $creatorB = User::factory()->creator()->create();

        $own = Article::factory()->for($creatorA, 'author')->create(['title' => 'Artikel Alpha']);
        $other = Article::factory()->for($creatorB, 'author')->create(['title' => 'Artikel Beta']);

        $this->actingAs($creatorA);

        $this->get(route('admin.articles.edit', ['article' => $own->id]))->assertOk();
        $this->get(route('admin.articles.edit', ['article' => $other->id]))->assertForbidden();

        Livewire::test(ArticleIndex::class)
            ->assertSee('Ajukan Publish ke Admin')
            ->assertDontSee('Publish Sekarang')
            ->call('publishNow', $own->id)
            ->assertForbidden();

        // Creator cannot request publish for another creator's article
        Livewire::test(ArticleIndex::class)
            ->call('requestPublish', $other->id)
            ->assertForbidden();

        // Creator CAN request publish for their own draft article
        Livewire::test(ArticleIndex::class)
            ->call('requestPublish', $own->id)
            ->assertDispatched('swal-notify');

        $this->assertSame(ArticleStatus::PendingReview, $own->fresh()->status);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'publish_requested',
            'subject_id' => $own->id,
        ]);

        Livewire::test(ArticleIndex::class)
            ->call('deleteArticle', $other->id)
            ->assertForbidden();

        Livewire::test(ArticleIndex::class)
            ->call('deleteArticle', $own->id)
            ->assertDispatched('swal-notify');

        $this->assertSoftDeleted('articles', ['id' => $own->id]);
    }

    public function test_edit_updates_fields_categories_cover_and_cleans_removed_inline_images_only_on_save(): void
    {
        Storage::fake(Article::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $service = app(ArticleContract::class);

        $catOld = Category::factory()->create(['name' => 'Lama', 'is_active' => true]);
        $catNew = Category::factory()->create(['name' => 'Baru', 'is_active' => true]);

        $inlineA = $service->storeInlineImage(UploadedFile::fake()->image('keep.png', 400, 300));
        $inlineB = $service->storeInlineImage(UploadedFile::fake()->image('drop.png', 400, 300));
        $oldCover = UploadedFile::fake()->image('old-cover.png', 640, 360)
            ->storeAs(Article::STORAGE_DIRECTORY, 'cover-33333333-3333-4333-8333-333333333333.png', Article::STORAGE_DISK);

        $article = $service->create($admin, [
            'title' => 'Judul Sebelum Edit',
            'content' => "![Keep]({$inlineA['url']})\n\n![Drop]({$inlineB['url']})",
            'category_ids' => [$catOld->id],
        ]);
        $article->forceFill(['featured_image_path' => $oldCover])->save();

        $this->actingAs($admin);

        // Removing a previously saved inline image before saving must NOT delete the file yet.
        $component = Livewire::test(ArticleEdit::class, ['article' => $article->id])
            ->assertSet('title', 'Judul Sebelum Edit')
            ->assertSet('slug', 'judul-sebelum-edit')
            ->call('removeInlineImage', $inlineB['filename']);

        Storage::disk(Article::STORAGE_DISK)->assertExists(Article::INLINE_IMAGE_DIRECTORY.'/'.$inlineB['filename']);

        $newCover = UploadedFile::fake()->image('new-cover.webp', 800, 450);

        $component
            ->set('title', 'Judul Sesudah Edit')
            ->set('selectedCategoryIds', [(string) $catNew->id])
            ->set('featuredImage', $newCover)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('swal-notify');

        $article->refresh();
        $this->assertSame('Judul Sesudah Edit', $article->title);
        $this->assertSame('judul-sebelum-edit', $article->slug);
        $this->assertSame([$catNew->id], $article->categories->pluck('id')->all());
        $this->assertNotSame($oldCover, $article->featured_image_path);

        Storage::disk(Article::STORAGE_DISK)->assertMissing($oldCover);
        Storage::disk(Article::STORAGE_DISK)->assertExists($article->featured_image_path);
        Storage::disk(Article::STORAGE_DISK)->assertExists(Article::INLINE_IMAGE_DIRECTORY.'/'.$inlineA['filename']);
        Storage::disk(Article::STORAGE_DISK)->assertMissing(Article::INLINE_IMAGE_DIRECTORY.'/'.$inlineB['filename']);

        $catDiffLog = Activity::query()
            ->where('log_name', 'articles')
            ->where('event', 'categories_assigned')
            ->where('subject_id', $article->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($catDiffLog);
        $this->assertSame(['Lama'], $catDiffLog->attribute_changes->get('old')['categories']);
        $this->assertSame(['Baru'], $catDiffLog->attribute_changes->get('attributes')['categories']);
    }

    public function test_force_delete_removes_record_cover_and_unshared_inline_images_only_after_soft_delete(): void
    {
        Storage::fake(Article::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $service = app(ArticleContract::class);
        $category = Category::factory()->create(['is_active' => true]);

        $sharedInline = $service->storeInlineImage(UploadedFile::fake()->image('shared.png', 300, 200));
        $uniqueInline = $service->storeInlineImage(UploadedFile::fake()->image('unique.png', 300, 200));
        $coverPath = UploadedFile::fake()->image('cover.png', 640, 360)
            ->storeAs(Article::STORAGE_DIRECTORY, 'cover-44444444-4444-4444-8444-444444444444.png', Article::STORAGE_DISK);

        $otherArticle = $service->create($admin, [
            'title' => 'Artikel Aktif Penyimpan Gambar Bersama',
            'content' => "Referensi bersama: ![Shared]({$sharedInline['url']})",
            'category_ids' => [$category->id],
        ]);

        $target = $service->create($admin, [
            'title' => 'Artikel Hapus Permanen',
            'content' => "![Unique]({$uniqueInline['url']})\n\n![Shared]({$sharedInline['url']})",
            'category_ids' => [$category->id],
        ]);
        $target->forceFill(['featured_image_path' => $coverPath])->save();

        // Active article cannot be force-deleted directly
        try {
            $service->forceDelete($admin, $target);
            $this->fail('Expected forceDelete on active article to throw InvalidArgumentException.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('tempat sampah', $exception->getMessage());
        }

        // Soft delete keeps files intact
        $service->delete($admin, $target);
        Storage::disk(Article::STORAGE_DISK)->assertExists($coverPath);
        Storage::disk(Article::STORAGE_DISK)->assertExists(Article::INLINE_IMAGE_DIRECTORY.'/'.$uniqueInline['filename']);

        // Force delete from Show redirects cleanly and deletes cover + unshared inline image, keeping shared inline image
        $this->actingAs($admin);
        Livewire::test(ArticleShow::class, ['article' => $target->id])
            ->assertSee('Hapus Permanen')
            ->call('forceDeleteArticle')
            ->assertRedirect(route('admin.articles.index', ['trash' => 'only']));

        $this->assertDatabaseMissing('articles', ['id' => $target->id]);
        $this->assertDatabaseMissing('article_category', ['article_id' => $target->id]);
        $this->assertDatabaseHas('articles', ['id' => $otherArticle->id]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'force_deleted',
        ]);

        Storage::disk(Article::STORAGE_DISK)->assertMissing($coverPath);
        Storage::disk(Article::STORAGE_DISK)->assertMissing(Article::INLINE_IMAGE_DIRECTORY.'/'.$uniqueInline['filename']);
        Storage::disk(Article::STORAGE_DISK)->assertExists(Article::INLINE_IMAGE_DIRECTORY.'/'.$sharedInline['filename']);
    }

    public function test_bulk_publish_bulk_delete_and_bulk_force_delete_respect_permissions_and_cleanup(): void
    {
        Storage::fake(Article::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $superAdmin = User::factory()->superAdmin()->create();
        $editor = User::factory()->editor()->create();
        $creatorA = User::factory()->creator()->create();
        $creatorB = User::factory()->creator()->create();
        $service = app(ArticleContract::class);
        $category = Category::factory()->create(['is_active' => true]);

        $inlineA = $service->storeInlineImage(UploadedFile::fake()->image('bulk-a.png', 300, 200));
        $coverA = UploadedFile::fake()->image('bulk-cover-a.png', 640, 360)
            ->storeAs(Article::STORAGE_DIRECTORY, 'cover-55555555-5555-4555-8555-555555555555.png', Article::STORAGE_DISK);

        $a1 = $service->create($creatorA, [
            'title' => 'Bulk Alpha One',
            'content' => "Konten satu ![A]({$inlineA['url']})",
            'category_ids' => [$category->id],
        ]);
        $a1->forceFill(['featured_image_path' => $coverA])->save();

        $a2 = $service->create($creatorB, [
            'title' => 'Bulk Beta Two',
            'content' => 'Konten dua untuk bulk action.',
            'category_ids' => [$category->id],
        ]);

        // Editor cannot call bulk actions
        $this->actingAs($editor);
        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $a1->id, (string) $a2->id])
            ->call('bulkPublish')
            ->assertForbidden();

        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $a1->id])
            ->call('bulkDelete')
            ->assertForbidden();

        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $a1->id])
            ->call('bulkForceDelete')
            ->assertForbidden();

        // Creator A cannot bulk-publish and cannot bulk-delete Creator B's article via ID tampering
        $this->actingAs($creatorA);
        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $a1->id])
            ->call('bulkPublish')
            ->assertForbidden();

        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $a1->id, (string) $a2->id])
            ->call('bulkDelete')
            ->assertDispatched('swal-notify');

        $this->assertSoftDeleted('articles', ['id' => $a1->id]);
        $this->assertFalse($a2->fresh()->trashed());

        // Super Admin restores a1, selects all on page, bulk publishes, bulk deletes, then bulk force-deletes
        $this->actingAs($superAdmin);
        $a1->refresh()->restore();

        Livewire::test(ArticleIndex::class)
            ->set('selectAllOnPage', true)
            ->assertSet('selectedIds', [(string) $a2->id, (string) $a1->id])
            ->assertSee('Publish Terpilih')
            ->assertSee('Hapus Terpilih')
            ->call('bulkPublish')
            ->assertSet('selectedIds', [])
            ->assertSet('selectAllOnPage', false);

        $this->assertSame(ArticleStatus::Published, $a1->fresh()->status);
        $this->assertSame(ArticleStatus::Published, $a2->fresh()->status);

        // Selection clears when switching trash filter
        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $a1->id, (string) $a2->id])
            ->call('bulkDelete')
            ->assertSet('selectedIds', []);

        $this->assertSoftDeleted('articles', ['id' => $a1->id]);
        $this->assertSoftDeleted('articles', ['id' => $a2->id]);

        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $a1->id])
            ->set('trashFilter', 'only')
            ->assertSet('selectedIds', [])
            ->set('selectAllOnPage', true)
            ->assertSee('Hapus Permanen Terpilih')
            ->call('bulkForceDelete')
            ->assertSet('selectedIds', [])
            ->assertDispatched('swal-notify');

        $this->assertDatabaseMissing('articles', ['id' => $a1->id]);
        $this->assertDatabaseMissing('articles', ['id' => $a2->id]);
        Storage::disk(Article::STORAGE_DISK)->assertMissing($coverA);
        Storage::disk(Article::STORAGE_DISK)->assertMissing(Article::INLINE_IMAGE_DIRECTORY.'/'.$inlineA['filename']);
    }

    public function test_role_specific_bulk_matrix_for_admin_editor_and_creator(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $superAdmin = User::factory()->superAdmin()->create();
        $editor = User::factory()->editor()->create();
        $creatorA = User::factory()->creator()->create();
        $creatorB = User::factory()->creator()->create();

        $ownDraft = Article::factory()->for($creatorA, 'author')->create([
            'title' => 'CreatorA Draft',
            'status' => ArticleStatus::Draft,
        ]);
        $otherDraft = Article::factory()->for($creatorB, 'author')->create([
            'title' => 'CreatorB Draft',
            'status' => ArticleStatus::Draft,
        ]);

        // 1. Editor: bulk request publish & cancel request publish across all authors, NO delete/publish/unpublish
        $this->actingAs($editor);
        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $ownDraft->id, (string) $otherDraft->id])
            ->assertSee('Ajukan Publish')
            ->assertSee('Batal Ajukan Publish')
            ->assertDontSee('Publish Terpilih')
            ->assertDontSee('Unpublish Terpilih')
            ->assertDontSee('Hapus Terpilih')
            ->call('bulkRequestPublish')
            ->assertSet('selectedIds', [])
            ->assertDispatched('swal-notify');

        $this->assertSame(ArticleStatus::PendingReview, $ownDraft->fresh()->status);
        $this->assertSame(ArticleStatus::PendingReview, $otherDraft->fresh()->status);

        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $ownDraft->id, (string) $otherDraft->id])
            ->call('bulkCancelRequestPublish')
            ->assertSet('selectedIds', [])
            ->assertDispatched('swal-notify');

        $this->assertSame(ArticleStatus::Draft, $ownDraft->fresh()->status);
        $this->assertSame(ArticleStatus::Draft, $otherDraft->fresh()->status);

        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $ownDraft->id])
            ->call('bulkUnpublish')
            ->assertForbidden();

        // Editor sees no checkboxes in Trash tab
        Livewire::test(ArticleIndex::class)
            ->set('trashFilter', 'only')
            ->assertDontSee('Pilih semua artikel di halaman ini');

        // 2. Creator: bulk request/cancel/delete/force-delete ONLY for own articles
        $this->actingAs($creatorA);
        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $ownDraft->id, (string) $otherDraft->id])
            ->assertSee('Ajukan Publish')
            ->assertSee('Batal Ajukan Publish')
            ->assertSee('Hapus Terpilih')
            ->assertDontSee('Publish Terpilih')
            ->assertDontSee('Unpublish Terpilih')
            ->call('bulkRequestPublish')
            ->assertSet('selectedIds', []);

        $this->assertSame(ArticleStatus::PendingReview, $ownDraft->fresh()->status);
        $this->assertSame(ArticleStatus::Draft, $otherDraft->fresh()->status);

        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $ownDraft->id, (string) $otherDraft->id])
            ->call('bulkCancelRequestPublish')
            ->assertSet('selectedIds', []);

        $this->assertSame(ArticleStatus::Draft, $ownDraft->fresh()->status);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'publish_request_cancelled',
            'subject_id' => $ownDraft->id,
        ]);

        // Creator A soft-deletes own draft (cannot affect Creator B), then force-deletes own from trash
        $otherDraft->delete();
        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $ownDraft->id])
            ->call('bulkDelete')
            ->assertSet('selectedIds', []);

        $this->assertSoftDeleted('articles', ['id' => $ownDraft->id]);

        Livewire::test(ArticleIndex::class)
            ->set('trashFilter', 'only')
            ->set('selectedIds', [(string) $ownDraft->id, (string) $otherDraft->id])
            ->assertSee('Hapus Permanen Terpilih')
            ->call('bulkForceDelete')
            ->assertSet('selectedIds', []);

        $this->assertDatabaseMissing('articles', ['id' => $ownDraft->id]);
        $this->assertSoftDeleted('articles', ['id' => $otherDraft->id]);

        // 3. Super Admin / Admin: bulk publish & bulk unpublish (NOT request/cancel publish)
        $otherDraft->refresh()->restore();
        $this->actingAs($superAdmin);

        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $otherDraft->id])
            ->assertSee('Publish Terpilih')
            ->assertSee('Unpublish Terpilih')
            ->assertSee('Hapus Terpilih')
            ->assertDontSee('Batal Ajukan Publish')
            ->call('bulkPublish')
            ->assertSet('selectedIds', []);

        $this->assertSame(ArticleStatus::Published, $otherDraft->fresh()->status);
        $this->assertNotNull($otherDraft->fresh()->published_at);

        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $otherDraft->id])
            ->call('bulkUnpublish')
            ->assertSet('selectedIds', []);

        $this->assertSame(ArticleStatus::Draft, $otherDraft->fresh()->status);
        $this->assertNull($otherDraft->fresh()->published_at);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'unpublished',
            'subject_id' => $otherDraft->id,
        ]);

        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $otherDraft->id])
            ->call('bulkRequestPublish')
            ->assertForbidden();

        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $otherDraft->id])
            ->call('bulkCancelRequestPublish')
            ->assertForbidden();
    }

    public function test_creator_cannot_edit_published_article_until_admin_approves_edit_request(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create(['name' => 'Admin Reviewer']);
        $editor = User::factory()->editor()->create(['name' => 'Editor Bebas']);
        $creator = User::factory()->creator()->create(['name' => 'Creator Penulis']);
        $otherCreator = User::factory()->creator()->create(['name' => 'Creator Lain']);
        $category = Category::factory()->create(['is_active' => true]);

        $article = Article::factory()->for($creator, 'author')->published()->create([
            'title' => 'Artikel Sudah Terbit',
        ]);
        $article->categories()->sync([$category->id]);

        // 1. Creator is blocked from editing published article via route, Livewire, and service
        $this->actingAs($creator);
        $this->get(route('admin.articles.edit', ['article' => $article->id]))->assertForbidden();
        Livewire::test(ArticleEdit::class, ['article' => $article->id])->assertForbidden();

        try {
            app(ArticleContract::class)->update($creator, $article, [
                'title' => 'Bypass Edit Langsung',
                'content' => 'Konten bypass.',
                'category_ids' => [$category->id],
            ]);
            $this->fail('Expected creator update on published article to throw InvalidArgumentException.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('izin edit', $exception->getMessage());
        }

        // Show & Index hide direct edit and delete and show "Ajukan Edit ke Admin"
        $indexResponse = $this->get(route('admin.articles.index'))
            ->assertOk()
            ->assertSee('Ajukan Edit ke Admin')
            ->assertDontSee('Edit artikel')
            ->assertDontSee('Hapus artikel');
        $this->assertStringNotContainsStringIgnoringCase('laravel', $indexResponse->getContent());

        $showResponse = $this->get(route('admin.articles.show', ['article' => $article->id]))
            ->assertOk()
            ->assertSee('Ajukan Edit ke Admin')
            ->assertSee('Edit &amp; Hapus Terkunci (Terbit)', false);
        $this->assertStringNotContainsStringIgnoringCase('laravel', $showResponse->getContent());

        // Editor and Admin can still edit published articles directly
        $this->actingAs($editor)->get(route('admin.articles.edit', ['article' => $article->id]))->assertOk();
        $this->actingAs($admin)->get(route('admin.articles.edit', ['article' => $article->id]))->assertOk();

        // Other creator cannot submit edit request for someone else's article
        $this->actingAs($otherCreator);
        Livewire::test(ArticleIndex::class)
            ->call('openEditRequestModal', $article->id)
            ->assertForbidden();

        // 2. Creator submits edit request, then cancels it
        $this->actingAs($creator);
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->call('openEditRequestModal', $article->id)
            ->set('editRequestReason', 'Salah ketik di paragraf awal.')
            ->call('submitEditRequest')
            ->assertHasNoErrors()
            ->assertDispatched('swal-notify');

        $article->refresh();
        $this->assertSame(ArticleStatus::Published, $article->status);
        $this->assertSame(ArticleEditRequestStatus::Pending, $article->edit_request_status);
        $this->assertSame('Salah ketik di paragraf awal.', $article->edit_request_reason);
        $this->assertSame($creator->id, $article->edit_requested_by);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'edit_requested',
            'subject_id' => $article->id,
        ]);

        // Creator cancels request
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->assertSee('Batal Ajukan Edit')
            ->call('cancelRequestEdit', $article->id)
            ->assertDispatched('swal-notify');

        $article->refresh();
        $this->assertNull($article->edit_request_status);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'edit_request_cancelled',
            'subject_id' => $article->id,
        ]);

        // Creator submits again
        Livewire::test(ArticleIndex::class)
            ->call('openEditRequestModal', $article->id)
            ->set('editRequestReason', 'Perbarui data statistik terbaru.')
            ->call('submitEditRequest')
            ->assertHasNoErrors();

        // Creator cannot approve their own request
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->call('approveEditRequest', $article->id)
            ->assertForbidden();

        // 3. Admin sees pending edit request filter and rejects first with note
        $this->actingAs($admin);
        Livewire::test(ArticleIndex::class)
            ->assertSee('Filter Pengajuan')
            ->assertSee('Menunggu Izin Edit')
            ->call('togglePendingEditRequestFilter')
            ->assertSet('editRequestFilter', 'any_pending')
            ->assertSee('Artikel Sudah Terbit')
            ->call('openReviewEditRequestModal', $article->id)
            ->set('reviewRejectionReason', 'Sedang menjadi artikel sorotan hari ini.')
            ->call('rejectEditRequest')
            ->assertHasNoErrors()
            ->assertDispatched('swal-notify');

        $article->refresh();
        $this->assertSame(ArticleStatus::Published, $article->status);
        $this->assertSame(ArticleEditRequestStatus::Rejected, $article->edit_request_status);
        $this->assertSame('Sedang menjadi artikel sorotan hari ini.', $article->edit_request_rejection_reason);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'edit_request_rejected',
            'subject_id' => $article->id,
        ]);

        // 4. Creator sees rejection notice and re-submits; Admin approves
        $this->actingAs($creator);
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->assertSee('Sedang menjadi artikel sorotan hari ini.')
            ->assertSee('Ajukan Edit Lagi')
            ->call('openEditRequestModal', $article->id)
            ->set('editRequestReason', 'Perbaikan mendesak pada angka laporan.')
            ->call('submitEditRequest')
            ->assertHasNoErrors();

        $this->actingAs($admin);
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->assertSee('Perbaikan mendesak pada angka laporan.')
            ->call('approveEditRequest', $article->id)
            ->assertDispatched('swal-notify');

        $article->refresh();
        $this->assertSame(ArticleStatus::Draft, $article->status);
        $this->assertNull($article->published_at);
        $this->assertSame(ArticleEditRequestStatus::Approved, $article->edit_request_status);
        $this->assertSame($admin->id, $article->edit_request_reviewed_by);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'edit_request_approved',
            'subject_id' => $article->id,
        ]);

        // 5. Creator can now edit, save, and request publish again
        $this->actingAs($creator);
        $this->get(route('admin.articles.edit', ['article' => $article->id]))->assertOk();

        Livewire::test(ArticleEdit::class, ['article' => $article->id])
            ->set('title', 'Artikel Sudah Terbit (Revisi)')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('swal-notify');

        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->assertSee('Izin edit telah disetujui admin')
            ->call('requestPublish')
            ->assertDispatched('swal-notify');

        $this->assertSame(ArticleStatus::PendingReview, $article->fresh()->status);

        // 6. Admin re-publishes -> edit request state resets cleanly and creator is locked again
        $this->actingAs($admin);
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->call('publishNow')
            ->assertDispatched('swal-notify');

        $article->refresh();
        $this->assertSame(ArticleStatus::Published, $article->status);
        $this->assertNotNull($article->published_at);
        $this->assertNull($article->edit_request_status);
        $this->assertNull($article->edit_request_reason);
        $this->assertNull($article->edit_requested_by);

        $this->actingAs($creator);
        $this->get(route('admin.articles.edit', ['article' => $article->id]))->assertForbidden();

        // 7. ActivityLogs renders Indonesian labels for the new events
        $activityLogs = new ActivityLogs;
        $this->assertSame('Ajukan Edit', $activityLogs->eventLabel('edit_requested'));
        $this->assertSame('Batal Ajukan Edit', $activityLogs->eventLabel('edit_request_cancelled'));
        $this->assertSame('Izin Edit Disetujui', $activityLogs->eventLabel('edit_request_approved'));
        $this->assertSame('Izin Edit Ditolak', $activityLogs->eventLabel('edit_request_rejected'));
    }

    public function test_only_admin_can_delete_published_articles_while_creator_can_delete_own_draft(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $creator = User::factory()->creator()->create();

        $published = Article::factory()->for($creator, 'author')->published()->create([
            'title' => 'Artikel Terbit Terkunci Hapus',
        ]);
        $draft = Article::factory()->for($creator, 'author')->create([
            'title' => 'Artikel Draft Boleh Hapus',
            'status' => ArticleStatus::Draft,
        ]);

        // Creator cannot delete published article via Index, Show, or Service
        $this->actingAs($creator);
        Livewire::test(ArticleIndex::class)
            ->call('deleteArticle', $published->id)
            ->assertForbidden();

        Livewire::test(ArticleShow::class, ['article' => $published->id])
            ->call('deleteArticle')
            ->assertForbidden();

        try {
            app(ArticleContract::class)->delete($creator, $published);
            $this->fail('Expected creator delete on published article to throw InvalidArgumentException.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('admin', $exception->getMessage());
        }

        // Creator bulk-deleting only published article does not delete it
        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $published->id])
            ->call('bulkDelete')
            ->assertDispatched('swal-notify');
        $this->assertFalse($published->fresh()->trashed());

        // Creator bulk-deleting mixed selection deletes only own draft, keeps published active
        Livewire::test(ArticleIndex::class)
            ->set('selectedIds', [(string) $published->id, (string) $draft->id])
            ->call('bulkDelete')
            ->assertDispatched('swal-notify');

        $this->assertFalse($published->fresh()->trashed());
        $this->assertSoftDeleted('articles', ['id' => $draft->id]);

        // Even if a published article were already trashed, creator cannot restore or force-delete it
        $published->delete();
        Livewire::test(ArticleShow::class, ['article' => $published->id])
            ->call('restoreArticle')
            ->assertForbidden();
        Livewire::test(ArticleShow::class, ['article' => $published->id])
            ->call('forceDeleteArticle')
            ->assertForbidden();

        // Admin can restore, delete, and force-delete the published article
        $this->actingAs($admin);
        Livewire::test(ArticleShow::class, ['article' => $published->id])
            ->call('restoreArticle')
            ->assertDispatched('swal-notify');
        $this->assertFalse($published->fresh()->trashed());

        Livewire::test(ArticleIndex::class)
            ->call('deleteArticle', $published->id)
            ->assertDispatched('swal-notify');
        $this->assertSoftDeleted('articles', ['id' => $published->id]);
    }

    public function test_creator_can_request_unpublish_and_delete_for_published_articles_and_admin_reviews(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $creator = User::factory()->creator()->create();

        $article = Article::factory()->for($creator, 'author')->published()->create([
            'title' => 'Artikel Ajuan Unpublish Hapus',
        ]);

        // Creator sees all three request buttons on Index and Show
        $this->actingAs($creator);
        $this->get(route('admin.articles.index'))
            ->assertOk()
            ->assertSee('Ajukan Edit ke Admin')
            ->assertSee('Ajukan Unpublish ke Admin')
            ->assertSee('Ajukan Hapus ke Admin');

        $this->get(route('admin.articles.show', ['article' => $article->id]))
            ->assertOk()
            ->assertSee('Ajukan Edit ke Admin')
            ->assertSee('Ajukan Unpublish')
            ->assertSee('Ajukan Hapus');

        // 1. Creator submits Unpublish request, cancels, re-submits, and Admin approves -> reverts to Draft
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->call('openEditRequestModal', $article->id, ArticleRequestType::Unpublish->value)
            ->set('editRequestReason', 'Informasi acara sudah berakhir.')
            ->call('submitEditRequest')
            ->assertHasNoErrors()
            ->assertDispatched('swal-notify');

        $article->refresh();
        $this->assertSame(ArticleStatus::Published, $article->status);
        $this->assertSame(ArticleRequestType::Unpublish, $article->edit_request_type);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'unpublish_requested',
            'subject_id' => $article->id,
        ]);

        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->assertSee('Batal Ajukan Unpublish')
            ->call('cancelRequestEdit', $article->id)
            ->assertDispatched('swal-notify');
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'unpublish_request_cancelled',
            'subject_id' => $article->id,
        ]);

        Livewire::test(ArticleIndex::class)
            ->call('openEditRequestModal', $article->id, ArticleRequestType::Unpublish->value)
            ->set('editRequestReason', 'Mohon ditarik dari publikasi.')
            ->call('submitEditRequest')
            ->assertHasNoErrors();

        $this->actingAs($admin);
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->assertSee('Setujui Unpublish')
            ->call('approveEditRequest', $article->id)
            ->assertDispatched('swal-notify');

        $article->refresh();
        $this->assertSame(ArticleStatus::Draft, $article->status);
        $this->assertNull($article->published_at);
        $this->assertSame(ArticleRequestType::Unpublish, $article->edit_request_type);
        $this->assertSame(ArticleEditRequestStatus::Approved, $article->edit_request_status);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'unpublish_request_approved',
            'subject_id' => $article->id,
        ]);

        $this->actingAs($creator);
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->assertSee('Pengajuan unpublish telah disetujui admin');

        // 2. Admin re-publishes -> Creator submits Delete request -> Admin rejects -> Creator re-submits -> Admin approves -> soft deleted
        $this->actingAs($admin);
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->call('publishNow')
            ->assertDispatched('swal-notify');

        $this->actingAs($creator);
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->call('openEditRequestModal', $article->id, ArticleRequestType::Delete->value)
            ->set('editRequestReason', 'Artikel duplikat dengan versi baru.')
            ->call('submitEditRequest')
            ->assertHasNoErrors();

        $article->refresh();
        $this->assertSame(ArticleStatus::Published, $article->status);
        $this->assertSame(ArticleRequestType::Delete, $article->edit_request_type);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'delete_requested',
            'subject_id' => $article->id,
        ]);

        $this->actingAs($admin);
        Livewire::test(ArticleIndex::class)
            ->assertSee('Menunggu Hapus')
            ->call('openReviewEditRequestModal', $article->id)
            ->set('reviewRejectionReason', 'Masih menerima trafik tinggi.')
            ->call('rejectEditRequest')
            ->assertHasNoErrors();

        $article->refresh();
        $this->assertFalse($article->trashed());
        $this->assertSame(ArticleEditRequestStatus::Rejected, $article->edit_request_status);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'delete_request_rejected',
            'subject_id' => $article->id,
        ]);

        $this->actingAs($creator);
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->assertSee('Masih menerima trafik tinggi.')
            ->call('openEditRequestModal', $article->id, ArticleRequestType::Delete->value)
            ->set('editRequestReason', 'Sudah dipastikan duplikat.')
            ->call('submitEditRequest')
            ->assertHasNoErrors();

        $this->actingAs($admin);
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->assertSee('Setujui Hapus')
            ->call('approveEditRequest', $article->id)
            ->assertDispatched('swal-notify');

        $this->assertSoftDeleted('articles', ['id' => $article->id]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'articles',
            'event' => 'delete_request_approved',
            'subject_id' => $article->id,
        ]);

        // Activity log labels cover all request types cleanly
        $activityLogs = new ActivityLogs;
        $this->assertSame('Ajukan Unpublish', $activityLogs->eventLabel('unpublish_requested'));
        $this->assertSame('Batal Ajukan Unpublish', $activityLogs->eventLabel('unpublish_request_cancelled'));
        $this->assertSame('Unpublish Disetujui', $activityLogs->eventLabel('unpublish_request_approved'));
        $this->assertSame('Unpublish Ditolak', $activityLogs->eventLabel('unpublish_request_rejected'));
        $this->assertSame('Ajukan Hapus', $activityLogs->eventLabel('delete_requested'));
        $this->assertSame('Batal Ajukan Hapus', $activityLogs->eventLabel('delete_request_cancelled'));
        $this->assertSame('Hapus Disetujui', $activityLogs->eventLabel('delete_request_approved'));
        $this->assertSame('Hapus Ditolak', $activityLogs->eventLabel('delete_request_rejected'));
    }

    public function test_granular_request_permissions_control_edit_unpublish_and_delete_requests(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $creator = User::factory()->creator()->create();
        $article = Article::factory()->for($creator, 'author')->published()->create([
            'title' => 'Artikel Uji Izin Granular',
        ]);

        // Creator can revoke only request_delete directly or via role permission change
        $creatorRole = Role::findByName('creator', 'web');
        $creatorRole->revokePermissionTo(UserPermission::RequestDeleteArticles->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($creator);

        $this->get(route('admin.articles.show', ['article' => $article->id]))
            ->assertOk()
            ->assertSee('Ajukan Edit ke Admin')
            ->assertSee('Ajukan Unpublish')
            ->assertDontSee('Ajukan Hapus');

        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->call('openEditRequestModal', $article->id, ArticleRequestType::Delete->value)
            ->assertForbidden();

        // Still allowed to open edit and unpublish modals
        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->call('openEditRequestModal', $article->id, ArticleRequestType::Edit->value)
            ->assertSet('editRequestType', ArticleRequestType::Edit->value);

        Livewire::test(ArticleShow::class, ['article' => $article->id])
            ->call('openEditRequestModal', $article->id, ArticleRequestType::Unpublish->value)
            ->assertSet('editRequestType', ArticleRequestType::Unpublish->value);
    }

    public function test_super_admin_does_not_see_bogus_edit_request_banner_on_pending_review_ai_article(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $superAdmin = User::factory()->superAdmin()->create();
        $aiArticle = Article::factory()->for($superAdmin, 'author')->create([
            'title' => 'Artikel AI Menunggu Terbit',
            'status' => ArticleStatus::PendingReview,
            'is_ai_generated' => true,
            'edit_request_status' => null,
            'edit_request_type' => null,
        ]);

        $realPendingEdit = Article::factory()->for($superAdmin, 'author')->published()->create([
            'title' => 'Artikel Terbit Minta Edit Asli',
            'edit_request_status' => ArticleEditRequestStatus::Pending,
            'edit_request_type' => ArticleRequestType::Edit,
            'edit_request_reason' => 'Perbaiki data.',
        ]);

        $this->actingAs($superAdmin);

        // On AI PendingReview article (no edit request in DB), Super Admin must NOT see Pengajuan Edit
        $this->get(route('admin.articles.show', ['article' => $aiArticle->id]))
            ->assertOk()
            ->assertSee('Menunggu Review')
            ->assertSee('Publish Sekarang')
            ->assertDontSee('Pengajuan Izin Edit Menunggu Tinjauan')
            ->assertDontSee('Tinjau Pengajuan Edit');

        $this->get(route('admin.articles.index', ['status' => ArticleStatus::PendingReview->value]))
            ->assertOk()
            ->assertSee('Artikel AI Menunggu Terbit')
            ->assertDontSee('Tinjau Pengajuan Edit');

        // On a REAL pending edit request, Super Admin MUST still see and be able to review/approve it
        $this->get(route('admin.articles.show', ['article' => $realPendingEdit->id]))
            ->assertOk()
            ->assertSee('Pengajuan Izin Edit Menunggu Tinjauan')
            ->assertSee('Tinjau Pengajuan Edit');
    }
}
