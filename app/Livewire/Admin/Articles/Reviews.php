<?php

namespace App\Livewire\Admin\Articles;

use App\Enums\ArticleStatus;
use App\Enums\UserPermission;
use App\Livewire\Admin\Articles\Concerns\ManagesEditRequests;
use App\Livewire\Concerns\HandlesActionErrors;
use App\Models\User;
use App\Services\Article\ArticleContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Review & Terbit')]
class Reviews extends Component
{
    use HandlesActionErrors, ManagesEditRequests, WithPagination;

    private const SORTABLE_COLUMNS = [
        'title',
        'author',
        'requested_at',
    ];

    private const VALID_TYPES = [
        'publish',
        'edit',
        'unpublish',
        'delete',
    ];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'type', except: '')]
    public string $requestTypeFilter = '';

    #[Url(as: 'sort', except: '')]
    public string $sortBy = '';

    #[Url(as: 'dir', except: '')]
    public string $sortDir = '';

    #[Url(as: 'per_page', except: 15)]
    public int $perPage = 15;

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
     * Authorize access to the admin review queue.
     */
    public function mount(): void
    {
        $this->ensureAuthorized();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingRequestTypeFilter(): void
    {
        if ($this->requestTypeFilter !== '' && ! in_array($this->requestTypeFilter, self::VALID_TYPES, true)) {
            $this->requestTypeFilter = '';
        }

        $this->resetPage();
    }

    public function updatingPerPage(): void
    {
        $this->perPage = in_array($this->perPage, [10, 15, 25, 50], true) ? $this->perPage : 15;
        $this->resetPage();
    }

    /**
     * Switch the active review queue filter tab cleanly.
     */
    public function setRequestTypeFilter(string $type): void
    {
        $this->ensureAuthorized();
        $this->requestTypeFilter = in_array($type, self::VALID_TYPES, true) ? $type : '';
        $this->resetPage();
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

        $this->resetPage();
    }

    /**
     * Reset all active search, type, and sorting filters.
     */
    public function resetFilters(): void
    {
        $this->ensureAuthorized();
        $this->reset(['search', 'requestTypeFilter', 'sortBy', 'sortDir']);
        $this->perPage = 15;
        $this->resetPage();
    }

    /**
     * Approve and immediately publish a pending-review article.
     */
    public function publishNow(int $articleId): void
    {
        $actor = $this->ensureAuthorized();
        $article = $this->articleService->findByIdWithRelations($articleId);

        abort_if($article === null, 404);
        abort_unless(Gate::forUser($actor)->allows('publish', $article), 403);

        $this->resetFeedback();

        $this->executeSafely(
            function () use ($actor, $article): void {
                $published = $this->articleService->publish($actor, $article);
                $this->notifySuccess("Artikel \"{$published->title}\" berhasil diterbitkan.", 'Terbit');
            },
            onError: fn(string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Reject a pending publication request and send the article back to Draft.
     */
    public function rejectPublishRequest(int $articleId): void
    {
        $actor = $this->ensureAuthorized();
        $article = $this->articleService->findByIdWithRelations($articleId);

        abort_if($article === null, 404);
        abort_unless(Gate::forUser($actor)->allows('publish', $article), 403);

        $this->resetFeedback();

        $this->executeSafely(
            function () use ($actor, $article): void {
                $draft = $this->articleService->rejectPublishRequest($actor, $article);
                $this->notifySuccess("Artikel \"{$draft->title}\" dikembalikan ke Draft.", 'Dikembalikan ke Draft');
            },
            onError: fn(string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    public function render(): View
    {
        $actor = $this->ensureAuthorized();

        $articles = $this->articleService->paginateReviewQueue(
            actor: $actor,
            filters: [
                'search' => $this->search,
                'request_type' => $this->requestTypeFilter,
                'sort_by' => $this->sortBy,
                'sort_dir' => $this->sortDir,
            ],
            perPage: $this->perPage,
        );

        $stats = $this->articleService->getReviewQueueStats($actor);

        $hasActiveFilters = trim($this->search) !== ''
            || $this->requestTypeFilter !== ''
            || $this->sortBy !== '';

        return view('livewire.admin.articles.reviews', [
            'articles' => $articles,
            'stats' => $stats,
            'hasActiveFilters' => $hasActiveFilters,
            'pendingReviewStatus' => ArticleStatus::PendingReview,
        ]);
    }

    /**
     * {@inheritDoc}
     */
    protected function resolveEditRequestActor(): User
    {
        return $this->ensureAuthorized();
    }

    /**
     * Ensure the authenticated user holds articles.publish to access the review queue.
     */
    private function ensureAuthorized(): User
    {
        /** @var User|null $user */
        $user = Auth::user();

        abort_unless($user !== null && $user->can(UserPermission::PublishArticles->value), 403);

        return $user;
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
