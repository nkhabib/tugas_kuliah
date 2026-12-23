<?php

namespace App\Livewire\Admin\Articles;

use App\Enums\ArticleStatus;
use App\Enums\UserPermission;
use App\Models\Article;
use App\Models\User;
use App\Services\Article\ArticleContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Berita & Artikel')]
class Index extends Component
{
    use WithPagination;

    private const SORTABLE_COLUMNS = [
        'title',
        'author',
        'status',
        'reading_time_minutes',
        'views_count',
        'is_featured',
        'created_at',
    ];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(as: 'category', except: '')]
    public string $categoryFilter = '';

    #[Url(as: 'author', except: '')]
    public string $authorFilter = '';

    #[Url(as: 'featured', except: '')]
    public string $featuredFilter = '';

    #[Url(as: 'trash', except: '')]
    public string $trashFilter = '';

    #[Url(as: 'sort', except: '')]
    public string $sortBy = '';

    #[Url(as: 'dir', except: '')]
    public string $sortDir = '';

    #[Url(as: 'per_page', except: 15)]
    public int $perPage = 15;

    /** @var list<string> */
    public array $selectedIds = [];

    public bool $selectAllOnPage = false;

    public string $statusMessage = '';

    public string $errorMessage = '';

    private ArticleContract $articleService;

    /**
     * Inject the article service contract on every Livewire request.
     */
    public function boot(ArticleContract $articleService): void
    {
        $this->articleService = $articleService;
    }

    /**
     * Authorize access to the article listing and surface flash feedback after redirects.
     */
    public function mount(): void
    {
        $this->ensureAuthorized();

        if (session()->has('article_status')) {
            $this->statusMessage = (string) session('article_status');
        }
    }

    public function updatingSearch(): void
    {
        $this->clearSelection();
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->clearSelection();
        $this->resetPage();
    }

    public function updatingCategoryFilter(): void
    {
        $this->clearSelection();
        $this->resetPage();
    }

    public function updatingAuthorFilter(): void
    {
        $this->clearSelection();
        $this->resetPage();
    }

    public function updatingFeaturedFilter(): void
    {
        $this->clearSelection();
        $this->resetPage();
    }

    public function updatingTrashFilter(): void
    {
        $this->clearSelection();
        $this->resetPage();
    }

    public function updatingPerPage(): void
    {
        $this->perPage = in_array($this->perPage, [10, 15, 25, 50], true) ? $this->perPage : 15;
        $this->clearSelection();
        $this->resetPage();
    }

    public function updatingPaginators(): void
    {
        $this->clearSelection();
    }

    /**
     * Toggle selecting all visible articles on the current page.
     */
    public function updatedSelectAllOnPage(bool $value): void
    {
        $actor = $this->ensureAuthorized();

        if (! $value) {
            $this->selectedIds = [];

            return;
        }

        $this->selectedIds = $this->currentPageArticles($actor)
            ->pluck('id')
            ->map(static fn (int $id): string => (string) $id)
            ->values()
            ->all();
    }

    /**
     * Clear any selected rows in the current table view.
     */
    public function clearSelection(): void
    {
        $this->selectedIds = [];
        $this->selectAllOnPage = false;
    }

    /**
     * Cycle table column sorting across 3 states: asc -> desc -> default.
     */
    public function sortByColumn(string $column): void
    {
        $this->ensureAuthorized();

        if (! in_array($column, self::SORTABLE_COLUMNS, true)) {
            return;
        }

        if ($this->sortBy !== $column) {
            $this->sortBy = $column;
            $this->sortDir = 'asc';
        } elseif ($this->sortDir === 'asc') {
            $this->sortDir = 'desc';
        } else {
            $this->sortBy = '';
            $this->sortDir = '';
        }

        $this->clearSelection();
        $this->resetPage();
    }

    /**
     * Reset all active filters and sorting back to default values.
     */
    public function resetFilters(): void
    {
        $this->ensureAuthorized();

        $this->reset([
            'search',
            'statusFilter',
            'categoryFilter',
            'authorFilter',
            'featuredFilter',
            'trashFilter',
            'sortBy',
            'sortDir',
        ]);
        $this->perPage = 15;
        $this->clearSelection();
        $this->resetPage();
    }

    /**
     * Publish an article immediately (authorized via ArticlePolicy::publish).
     */
    public function publishNow(int $articleId): void
    {
        $this->runArticleAction($articleId, 'publish', function (User $actor, Article $article): void {
            $published = $this->articleService->publish($actor, $article);
            $this->notifySuccess("Artikel \"{$published->title}\" berhasil diterbitkan.", 'Terbit');
        });
    }

    /**
     * Revert a published article back to draft (Super Admin / Admin).
     */
    public function unpublishArticle(int $articleId): void
    {
        $this->runArticleAction($articleId, 'unpublish', function (User $actor, Article $article): void {
            $draft = $this->articleService->unpublish($actor, $article);
            $this->notifySuccess("Artikel \"{$draft->title}\" dikembalikan ke draft (unpublish).", 'Batal Terbit');
        });
    }

    /**
     * Submit a draft article for admin publish review (Editor / Creator).
     */
    public function requestPublish(int $articleId): void
    {
        $this->runArticleAction($articleId, 'requestPublish', function (User $actor, Article $article): void {
            $submitted = $this->articleService->requestPublish($actor, $article);
            $this->notifySuccess("Artikel \"{$submitted->title}\" diajukan untuk review admin.", 'Pengajuan Terkirim');
        });
    }

    /**
     * Cancel a pending publication request and return the article to draft (Editor / Creator).
     */
    public function cancelRequestPublish(int $articleId): void
    {
        $this->runArticleAction($articleId, 'cancelRequestPublish', function (User $actor, Article $article): void {
            $draft = $this->articleService->cancelRequestPublish($actor, $article);
            $this->notifySuccess("Pengajuan publish untuk \"{$draft->title}\" dibatalkan.", 'Pengajuan Dibatalkan');
        });
    }

    /**
     * Soft-delete an article so it moves to the trash.
     */
    public function deleteArticle(int $articleId): void
    {
        $this->runArticleAction($articleId, 'delete', function (User $actor, Article $article): void {
            $title = $article->title;
            $this->articleService->delete($actor, $article);
            $this->notifySuccess("Artikel \"{$title}\" dipindahkan ke tempat sampah.", 'Dipindahkan ke Sampah');
        });
    }

    /**
     * Restore a soft-deleted article from the trash.
     */
    public function restoreArticle(int $articleId): void
    {
        $this->runArticleAction($articleId, 'restore', function (User $actor, Article $article): void {
            $restored = $this->articleService->restore($actor, $article);
            $this->clearSelection();
            $this->notifySuccess("Artikel \"{$restored->title}\" berhasil dipulihkan dari tempat sampah.", 'Dipulihkan');
        });
    }

    /**
     * Permanently delete a soft-deleted article and its stored images.
     */
    public function forceDeleteArticle(int $articleId): void
    {
        $this->runArticleAction($articleId, 'forceDelete', function (User $actor, Article $article): void {
            $title = $article->title;
            $filesDeleted = $this->articleService->forceDelete($actor, $article);
            $this->clearSelection();

            $fileInfo = $filesDeleted > 0 ? " beserta {$filesDeleted} berkas gambar" : '';
            $this->notifySuccess("Artikel \"{$title}\"{$fileInfo} berhasil dihapus permanen.", 'Dihapus Permanen');
        });
    }

    /**
     * Soft-delete all selected active articles permitted for the actor.
     */
    public function bulkDelete(): void
    {
        $actor = $this->ensureAuthorized();
        abort_unless($actor->can(UserPermission::DeleteArticles->value), 403);
        $this->resetFeedback();

        try {
            $count = $this->articleService->bulkDelete($actor, $this->selectedIds);
            $this->clearSelection();
            $this->notifySuccess("{$count} artikel berhasil dipindahkan ke tempat sampah.", 'Dipindahkan ke Sampah');
        } catch (InvalidArgumentException $exception) {
            $this->notifyError($exception->getMessage());
        }
    }

    /**
     * Permanently delete all selected trashed articles and clean up their stored images.
     */
    public function bulkForceDelete(): void
    {
        $actor = $this->ensureAuthorized();
        abort_unless($actor->can(UserPermission::DeleteArticles->value), 403);
        $this->resetFeedback();

        try {
            $result = $this->articleService->bulkForceDelete($actor, $this->selectedIds);
            $this->clearSelection();

            $fileInfo = $result['files_count'] > 0 ? " beserta {$result['files_count']} berkas gambar" : '';
            $this->notifySuccess("{$result['articles_count']} artikel{$fileInfo} berhasil dihapus permanen.", 'Dihapus Permanen');
        } catch (InvalidArgumentException $exception) {
            $this->notifyError($exception->getMessage());
        }
    }

    /**
     * Publish all selected non-published active articles permitted for the actor.
     */
    public function bulkPublish(): void
    {
        $this->runBulkAction(
            UserPermission::PublishArticles,
            fn (User $actor): int => $this->articleService->bulkPublish($actor, $this->selectedIds),
            static fn (int $count): string => "{$count} artikel berhasil diterbitkan.",
            'Terbit',
        );
    }

    /**
     * Unpublish all selected published active articles back to draft.
     */
    public function bulkUnpublish(): void
    {
        $this->runBulkAction(
            UserPermission::PublishArticles,
            fn (User $actor): int => $this->articleService->bulkUnpublish($actor, $this->selectedIds),
            static fn (int $count): string => "{$count} artikel berhasil di-unpublish (kembali ke draft).",
            'Batal Terbit',
        );
    }

    /**
     * Submit all selected draft active articles for admin publish review.
     */
    public function bulkRequestPublish(): void
    {
        $actor = $this->ensureAuthorized();
        abort_unless($this->canUseRequestPublishBulk($actor), 403);
        $this->resetFeedback();

        try {
            $count = $this->articleService->bulkRequestPublish($actor, $this->selectedIds);
            $this->clearSelection();
            $this->notifySuccess("{$count} artikel diajukan untuk review admin.", 'Pengajuan Terkirim');
        } catch (InvalidArgumentException $exception) {
            $this->notifyError($exception->getMessage());
        }
    }

    /**
     * Cancel publish requests for all selected pending-review active articles.
     */
    public function bulkCancelRequestPublish(): void
    {
        $actor = $this->ensureAuthorized();
        abort_unless($this->canUseRequestPublishBulk($actor), 403);
        $this->resetFeedback();

        try {
            $count = $this->articleService->bulkCancelRequestPublish($actor, $this->selectedIds);
            $this->clearSelection();
            $this->notifySuccess("Pengajuan publish untuk {$count} artikel berhasil dibatalkan.", 'Pengajuan Dibatalkan');
        } catch (InvalidArgumentException $exception) {
            $this->notifyError($exception->getMessage());
        }
    }

    public function render(): View
    {
        $actor = $this->ensureAuthorized();
        $canViewAll = Gate::forUser($actor)->allows('viewAll', Article::class);
        $canCreate = Gate::forUser($actor)->allows('create', Article::class);
        $canBulkPublish = $actor->can(UserPermission::PublishArticles->value);
        $canBulkRequestPublish = $this->canUseRequestPublishBulk($actor);
        $canBulkDelete = $actor->can(UserPermission::DeleteArticles->value);
        $showCheckboxes = $this->trashFilter === 'only'
            ? $canBulkDelete
            : ($canBulkPublish || $canBulkRequestPublish || $canBulkDelete);

        $effectiveAuthorFilter = $canViewAll ? $this->authorFilter : '';

        $articles = $this->currentPageArticles($actor);

        $hasActiveFilters = trim($this->search) !== ''
            || $this->statusFilter !== ''
            || $this->categoryFilter !== ''
            || $effectiveAuthorFilter !== ''
            || $this->featuredFilter !== ''
            || $this->trashFilter !== ''
            || $this->sortBy !== '';

        return view('livewire.admin.articles.index', [
            'actor' => $actor,
            'articles' => $articles,
            'stats' => $this->articleService->getOverviewStatsForActor($actor),
            'categories' => $this->articleService->getActiveCategories(),
            'authors' => $this->articleService->listAuthorsForFilter($actor),
            'statuses' => ArticleStatus::cases(),
            'canViewAll' => $canViewAll,
            'canCreate' => $canCreate,
            'canBulkPublish' => $canBulkPublish,
            'canBulkRequestPublish' => $canBulkRequestPublish,
            'canBulkDelete' => $canBulkDelete,
            'showCheckboxes' => $showCheckboxes,
            'hasActiveFilters' => $hasActiveFilters,
        ]);
    }

    /**
     * Fetch the paginated articles for the current filter/sort state scoped to the actor.
     *
     * @return LengthAwarePaginator<int, Article>
     */
    private function currentPageArticles(User $actor)
    {
        $canViewAll = Gate::forUser($actor)->allows('viewAll', Article::class);

        return $this->articleService->paginateForActor(
            actor: $actor,
            filters: [
                'search' => $this->search,
                'status' => $this->statusFilter,
                'category_id' => $this->categoryFilter,
                'author_id' => $canViewAll ? $this->authorFilter : '',
                'featured' => $this->featuredFilter,
                'trash' => $this->trashFilter,
                'sort_by' => $this->sortBy,
                'sort_dir' => $this->sortDir,
            ],
            perPage: $this->perPage,
        );
    }

    /**
     * Ensure the current authenticated user is allowed to view the article index.
     */
    private function ensureAuthorized(): User
    {
        /** @var User|null $user */
        $user = Auth::user();

        abort_unless($user !== null && Gate::forUser($user)->allows('viewAny', Article::class), 403);

        return $user;
    }

    /**
     * Shared guard wrapper for row-level article mutations with clean error handling.
     *
     * @param  callable(User, Article): void  $callback
     */
    private function runArticleAction(int $articleId, string $ability, callable $callback): void
    {
        $actor = $this->ensureAuthorized();
        $this->statusMessage = '';
        $this->errorMessage = '';

        $article = $this->articleService->findByIdWithRelations($articleId);

        abort_if($article === null, 404);
        abort_unless(Gate::forUser($actor)->allows($ability, $article), 403);

        try {
            $callback($actor, $article);
        } catch (InvalidArgumentException $exception) {
            $this->errorMessage = $exception->getMessage();
            $this->dispatch('swal-notify', icon: 'error', title: 'Gagal', text: $exception->getMessage());
        }
    }

    /**
     * Determine whether the actor uses the request/cancel-publish workflow instead of direct publishing.
     */
    private function canUseRequestPublishBulk(User $actor): bool
    {
        return $actor->can(UserPermission::RequestPublishArticles->value)
            && ! $actor->can(UserPermission::PublishArticles->value);
    }

    /**
     * Shared guard wrapper for bulk permission-checked article operations.
     *
     * @param  callable(User): int  $callback
     * @param  callable(int): string  $successMessage
     */
    private function runBulkAction(UserPermission $permission, callable $callback, callable $successMessage, string $title): void
    {
        $actor = $this->ensureAuthorized();
        abort_unless($actor->can($permission->value), 403);
        $this->resetFeedback();

        try {
            $count = $callback($actor);
            $this->clearSelection();
            $this->notifySuccess($successMessage($count), $title);
        } catch (InvalidArgumentException $exception) {
            $this->notifyError($exception->getMessage());
        }
    }

    /**
     * Clear status and error feedback banners.
     */
    private function resetFeedback(): void
    {
        $this->statusMessage = '';
        $this->errorMessage = '';
    }

    /**
     * Set success banner and trigger SweetAlert2 notification.
     */
    private function notifySuccess(string $message, string $title = 'Berhasil'): void
    {
        $this->statusMessage = $message;
        $this->dispatch('swal-notify', icon: 'success', title: $title, text: $message);
    }

    /**
     * Set error banner and trigger SweetAlert2 notification.
     */
    private function notifyError(string $message, string $title = 'Gagal'): void
    {
        $this->errorMessage = $message;
        $this->dispatch('swal-notify', icon: 'error', title: $title, text: $message);
    }
}
