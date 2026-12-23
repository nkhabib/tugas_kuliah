<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Admin\Articles\Index as ArticleIndex;
use App\Livewire\Admin\Articles\Show as ArticleShow;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use App\Services\Article\ArticleContract;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ArticleReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_users_without_permission_cannot_access_article_read_routes(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $author = User::factory()->creator()->create();
        $article = Article::factory()->for($author, 'author')->create();

        $this->get(route('admin.articles.index'))
            ->assertRedirect(route('admin.login'));

        $this->get(route('admin.articles.show', ['article' => $article->id]))
            ->assertRedirect(route('admin.login'));

        $this->get(route('admin.articles.cover', ['article' => $article->id]))
            ->assertRedirect(route('admin.login'));

        $noRole = User::factory()->create();
        $this->actingAs($noRole)->get(route('admin.articles.index'))->assertForbidden();
        $this->actingAs($noRole)->get(route('admin.articles.show', ['article' => $article->id]))->assertForbidden();
        $this->actingAs($noRole)->get(route('admin.articles.cover', ['article' => $article->id]))->assertForbidden();

        $categoriesOnly = User::factory()->create();
        $categoriesOnly->givePermissionTo(UserPermission::ViewCategories->value);
        $this->actingAs($categoriesOnly)->get(route('admin.articles.index'))->assertForbidden();
    }

    public function test_role_permission_matrix_and_database_seeder_include_editor_role(): void
    {
        $this->seed(DatabaseSeeder::class);

        $editor = User::query()->where('email', 'editor@example.com')->firstOrFail();
        $this->assertTrue($editor->hasRole(UserRole::Editor));
        $this->assertSame('Editor', $editor->roleLabel());

        // Editor: read all, edit, request publish; NO create, delete, or direct publish
        $this->assertTrue($editor->can(UserPermission::ViewArticles->value));
        $this->assertTrue($editor->can(UserPermission::ViewAllArticles->value));
        $this->assertTrue($editor->can(UserPermission::EditArticles->value));
        $this->assertTrue($editor->can(UserPermission::RequestPublishArticles->value));
        $this->assertTrue($editor->can(UserPermission::ViewCategories->value));
        $this->assertFalse($editor->can(UserPermission::CreateArticles->value));
        $this->assertFalse($editor->can(UserPermission::DeleteArticles->value));
        $this->assertFalse($editor->can(UserPermission::PublishArticles->value));

        // Creator: scoped to own articles (no view_all, no publish, CAN request_publish for own articles)
        $creator = User::factory()->creator()->create();
        $this->assertTrue($creator->can(UserPermission::ViewArticles->value));
        $this->assertTrue($creator->can(UserPermission::CreateArticles->value));
        $this->assertTrue($creator->can(UserPermission::EditArticles->value));
        $this->assertTrue($creator->can(UserPermission::DeleteArticles->value));
        $this->assertTrue($creator->can(UserPermission::RequestPublishArticles->value));
        $this->assertFalse($creator->can(UserPermission::ViewAllArticles->value));
        $this->assertFalse($creator->can(UserPermission::PublishArticles->value));

        // Admin: full editorial access including view_all and publish
        $admin = User::factory()->admin()->create();
        $this->assertTrue($admin->can(UserPermission::ViewAllArticles->value));
        $this->assertTrue($admin->can(UserPermission::PublishArticles->value));
        $this->assertTrue($admin->can(UserPermission::DeleteArticles->value));
    }

    public function test_super_admin_admin_and_editor_can_view_all_articles_with_role_specific_actions(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $creatorA = User::factory()->creator()->create(['name' => 'Penulis Alpha']);
        $creatorB = User::factory()->creator()->create(['name' => 'Penulis Beta']);

        $articleA = Article::factory()->for($creatorA, 'author')->create(['title' => 'Artikel Milik Alpha']);
        $articleB = Article::factory()->for($creatorB, 'author')->create(['title' => 'Artikel Milik Beta']);

        // Super Admin sees all and has Create, Edit, Publish Sekarang, and Delete (NOT Ajukan Publish)
        $superAdmin = User::factory()->superAdmin()->create();
        $superResponse = $this->actingAs($superAdmin)
            ->get(route('admin.articles.index'))
            ->assertOk()
            ->assertSee('Artikel Milik Alpha')
            ->assertSee('Artikel Milik Beta')
            ->assertSee('Tulis Artikel')
            ->assertSee('Semua Penulis')
            ->assertSee('Edit artikel')
            ->assertSee('Publish Sekarang')
            ->assertSee('Hapus artikel')
            ->assertDontSee('Ajukan Publish ke Admin');
        $this->assertStringNotContainsStringIgnoringCase('laravel', $superResponse->getContent());

        // Admin sees all and has Create, Edit, Publish Sekarang, and Delete (NOT Ajukan Publish)
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('admin.articles.index'))
            ->assertOk()
            ->assertSee('Artikel Milik Alpha')
            ->assertSee('Artikel Milik Beta')
            ->assertSee('Tulis Artikel')
            ->assertSee('Publish Sekarang')
            ->assertDontSee('Ajukan Publish ke Admin');

        // Editor sees all, sees Edit & Ajukan Publish, does NOT see Tulis Artikel, Publish Sekarang, or Hapus
        $editor = User::factory()->editor()->create();
        $this->actingAs($editor)
            ->get(route('admin.articles.index'))
            ->assertOk()
            ->assertSee('Artikel Milik Alpha')
            ->assertSee('Artikel Milik Beta')
            ->assertSee('Semua Penulis')
            ->assertSee('Edit artikel')
            ->assertSee('Ajukan Publish ke Admin')
            ->assertDontSee('Publish Sekarang')
            ->assertDontSee('Tulis Artikel')
            ->assertDontSee('Hapus artikel');

        // Editor cannot access article creation route
        $this->actingAs($editor)->get(route('admin.articles.create'))->assertForbidden();

        // Editor can view both articles' detail pages
        $this->actingAs($editor)->get(route('admin.articles.show', ['article' => $articleA->id]))->assertOk();
        $this->actingAs($editor)->get(route('admin.articles.show', ['article' => $articleB->id]))->assertOk();
    }

    public function test_creator_can_only_view_own_articles_and_cannot_bypass_via_filters_or_direct_url(): void
    {
        Storage::fake(Article::STORAGE_DISK);
        $this->seed(RolePermissionSeeder::class);

        $creatorA = User::factory()->creator()->create(['name' => 'Alpha']);
        $creatorB = User::factory()->creator()->create(['name' => 'Beta']);

        $ownArticle = Article::factory()->for($creatorA, 'author')->create(['title' => 'Tulisan Pribadi Alpha']);

        $coverPath = UploadedFile::fake()->image('secret.png', 640, 360)
            ->storeAs(Article::STORAGE_DIRECTORY, 'cover-22222222-2222-4222-8222-222222222222.png', Article::STORAGE_DISK);

        $otherArticle = Article::factory()->for($creatorB, 'author')->create([
            'title' => 'Tulisan Rahasia Beta',
            'featured_image_path' => $coverPath,
        ]);

        $this->actingAs($creatorA);

        // Index only shows own article and scoped stats
        Livewire::test(ArticleIndex::class)
            ->assertSee('Artikel Saya')
            ->assertSee('Tulisan Pribadi Alpha')
            ->assertDontSee('Tulisan Rahasia Beta')
            ->assertDontSee('Semua Penulis')
            // Trying to tamper with authorFilter must not expose another creator's articles
            ->set('authorFilter', (string) $creatorB->id)
            ->assertSee('Tulisan Pribadi Alpha')
            ->assertDontSee('Tulisan Rahasia Beta');

        // Own article detail succeeds
        $this->get(route('admin.articles.show', ['article' => $ownArticle->id]))
            ->assertOk()
            ->assertSee('Tulisan Pribadi Alpha');

        // Other creator's article detail & private cover return 403 Forbidden
        $this->get(route('admin.articles.show', ['article' => $otherArticle->id]))->assertForbidden();
        $this->get(route('admin.articles.cover', ['article' => $otherArticle->id]))->assertForbidden();

        // Direct Livewire Show mount also aborts 403
        Livewire::test(ArticleShow::class, ['article' => $otherArticle->id])->assertForbidden();

        // Admin can stream the same cover image securely
        $admin = User::factory()->admin()->create();
        $coverResponse = $this->actingAs($admin)
            ->get(route('admin.articles.cover', ['article' => $otherArticle->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString('sandbox', (string) $coverResponse->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('private', (string) $coverResponse->headers->get('Cache-Control'));

        // Nonexistent article ID returns 404
        $this->actingAs($admin)->get(route('admin.articles.show', ['article' => 999999]))->assertNotFound();
    }

    public function test_detail_page_renders_metadata_categories_tags_sanitized_markdown_and_trashed_notice(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $tech = Category::factory()->create(['name' => 'Teknologi']);
        $ai = Category::factory()->create(['name' => 'AI']);

        $article = Article::factory()->for($admin, 'author')->featured()->create([
            'title' => 'Artikel Detail Lengkap',
            'excerpt' => 'Ringkasan editorial yang informatif.',
            'content' => "## Subjudul Aman\n\n<script>alert('xss')</script>\n\nParagraf isi artikel.",
            'tags' => ['riset', 'kampus'],
            'meta_title' => 'SEO Detail Lengkap',
            'meta_description' => 'Meta deskripsi lengkap.',
        ]);
        $article->categories()->sync([$tech->id, $ai->id]);

        $response = $this->actingAs($admin)
            ->get(route('admin.articles.show', ['article' => $article->id]))
            ->assertOk()
            ->assertSee('Artikel Detail Lengkap')
            ->assertSee('Ringkasan editorial yang informatif.')
            ->assertSee('<h2>Subjudul Aman</h2>', false)
            ->assertDontSee("<script>alert('xss')</script>", false)
            ->assertDontSee("alert('xss')", false)
            ->assertSee('Teknologi')
            ->assertSee('AI')
            ->assertSee('#riset')
            ->assertSee('#kampus')
            ->assertSee('SEO Detail Lengkap')
            ->assertSee('Meta deskripsi lengkap.');

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());

        // Soft-deleted article remains readable with trash notice for authorized users
        $article->delete();
        $this->actingAs($admin)
            ->get(route('admin.articles.show', ['article' => $article->id]))
            ->assertOk()
            ->assertSee('Di Tempat Sampah');
    }

    public function test_filters_trash_view_and_three_state_sorting_work_correctly(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create(['name' => 'Zara Admin']);
        $editor = User::factory()->editor()->create(['name' => 'Adam Editor']);

        $tech = Category::factory()->create(['name' => 'Teknologi']);
        $news = Category::factory()->create(['name' => 'Berita']);

        $a1 = Article::factory()->for($admin, 'author')->create([
            'title' => 'Alpha Draft Tech',
            'status' => ArticleStatus::Draft,
            'is_featured' => false,
            'reading_time_minutes' => 2,
            'created_at' => now()->subDays(2),
        ]);
        $a1->categories()->sync([$tech->id]);

        $a2 = Article::factory()->for($editor, 'author')->published()->featured()->create([
            'title' => 'Zeta Published News',
            'reading_time_minutes' => 10,
            'created_at' => now()->subDay(),
        ]);
        $a2->categories()->sync([$news->id]);

        $trashed = Article::factory()->for($admin, 'author')->create([
            'title' => 'Artikel Di Sampah',
        ]);
        $trashed->delete();

        $this->actingAs($admin);

        Livewire::test(ArticleIndex::class)
            ->assertSee('Alpha Draft Tech')
            ->assertSee('Zeta Published News')
            ->assertDontSee('Artikel Di Sampah')
            // Search filter
            ->set('search', 'Zeta')
            ->assertSee('Zeta Published News')
            ->assertDontSee('Alpha Draft Tech')
            ->call('resetFilters')
            // Status filter
            ->set('statusFilter', ArticleStatus::Draft->value)
            ->assertSee('Alpha Draft Tech')
            ->assertDontSee('Zeta Published News')
            ->call('resetFilters')
            // Category filter
            ->set('categoryFilter', (string) $news->id)
            ->assertSee('Zeta Published News')
            ->assertDontSee('Alpha Draft Tech')
            ->call('resetFilters')
            // Author filter
            ->set('authorFilter', (string) $editor->id)
            ->assertSee('Zeta Published News')
            ->assertDontSee('Alpha Draft Tech')
            ->call('resetFilters')
            // Featured filter
            ->set('featuredFilter', '1')
            ->assertSee('Zeta Published News')
            ->assertDontSee('Alpha Draft Tech')
            ->call('resetFilters')
            // Trash filter
            ->set('trashFilter', 'only')
            ->assertSee('Artikel Di Sampah')
            ->assertDontSee('Alpha Draft Tech')
            ->call('resetFilters')
            // 3-state sort cycle on title
            ->call('sortByColumn', 'title')
            ->assertSet('sortBy', 'title')
            ->assertSet('sortDir', 'asc')
            ->assertSeeInOrder(['Alpha Draft Tech', 'Zeta Published News'])
            ->call('sortByColumn', 'title')
            ->assertSet('sortDir', 'desc')
            ->assertSeeInOrder(['Zeta Published News', 'Alpha Draft Tech'])
            ->call('sortByColumn', 'title')
            ->assertSet('sortBy', '')
            ->assertSet('sortDir', '')
            // Sort by author correlated subquery
            ->call('sortByColumn', 'author')
            ->assertSet('sortDir', 'asc')
            ->assertSeeInOrder(['Zeta Published News', 'Alpha Draft Tech'])
            // Invalid sort column ignored
            ->call('sortByColumn', 'password; DROP TABLE articles')
            ->assertSet('sortBy', 'author');
    }

    public function test_persistent_middleware_blocks_index_updates_after_view_permission_revoked(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->givePermissionTo(UserPermission::ViewArticles->value);

        $this->actingAs($user);

        $component = Livewire::test(ArticleIndex::class);

        $user->revokePermissionTo(UserPermission::ViewArticles->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component->call('resetFilters')->assertForbidden();
    }

    public function test_author_filter_dropdown_includes_trashed_article_authors_and_writers_without_articles(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create(['name' => 'Admin Penulis']);
        $creatorNoArticles = User::factory()->creator()->create(['name' => 'Creator Baru']);
        $creatorTrashedOnly = User::factory()->creator()->create(['name' => 'Creator Sampah']);
        $unrelatedUser = User::factory()->create(['name' => 'Pengguna Biasa']);

        $trashed = Article::factory()->for($creatorTrashedOnly, 'author')->create([
            'title' => 'Artikel Hanya Di Sampah',
        ]);
        $trashed->delete();

        $this->actingAs($admin);

        Livewire::test(ArticleIndex::class)
            ->assertSee('Admin Penulis')
            ->assertSee('Creator Baru')
            ->assertSee('Creator Sampah')
            ->assertDontSee($unrelatedUser->name);

        // Creator without articles.view_all still receives no author options
        $this->actingAs($creatorNoArticles);
        $this->assertTrue(app(ArticleContract::class)->listAuthorsForFilter($creatorNoArticles)->isEmpty());
    }

    public function test_author_filter_dropdown_includes_trashed_article_authors_and_writers_without_articles(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create(['name' => 'Admin Penulis']);
        $creatorNoArticles = User::factory()->creator()->create(['name' => 'Creator Baru']);
        $creatorTrashedOnly = User::factory()->creator()->create(['name' => 'Creator Sampah']);
        $unrelatedUser = User::factory()->create(['name' => 'Pengguna Biasa']);

        $trashed = Article::factory()->for($creatorTrashedOnly, 'author')->create([
            'title' => 'Artikel Hanya Di Sampah',
        ]);
        $trashed->delete();

        $this->actingAs($admin);

        Livewire::test(ArticleIndex::class)
            ->assertSee('Admin Penulis')
            ->assertSee('Creator Baru')
            ->assertSee('Creator Sampah')
            ->assertDontSee($unrelatedUser->name);

        // Creator without articles.view_all still receives no author options
        $this->actingAs($creatorNoArticles);
        $this->assertTrue(app(\App\Services\Article\ArticleContract::class)->listAuthorsForFilter($creatorNoArticles)->isEmpty());
    }
}
