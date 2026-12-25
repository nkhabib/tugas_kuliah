<?php

namespace App\Livewire\Admin\Articles;

use App\Enums\ArticleEditRequestStatus;
use App\Enums\ArticleRequestType;
use App\Enums\ArticleStatus;
use App\Enums\UserPermission;
use App\Livewire\Admin\Articles\Concerns\ManagesEditRequests;
use App\Livewire\Concerns\HandlesActionErrors;
use App\Models\Article;
use App\Models\User;
use App\Services\ActivityLog\ActivityLogContract;
use App\Services\Article\ArticleContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Detail Artikel')]
class Show extends Component
{
    use HandlesActionErrors, ManagesEditRequests;

    public int $articleId;

    public string $historyFilter = 'all';

    public int $historyLimit = 10;

    public string $statusMessage = '';

    public string $errorMessage = '';

    private ArticleContract $articleService;

    private ActivityLogContract $activityLogService;

    /**
     * Inject the article and activity log service contracts on every Livewire request.
     */
    public function boot(ArticleContract $articleService, ActivityLogContract $activityLogService): void
    {
        $this->articleService = $articleService;
        $this->activityLogService = $activityLogService;
    }

    /**
     * Filter the article history timeline by action group.
     */
    public function setHistoryFilter(string $group): void
    {
        $this->resolveAuthorizedArticle();
        $this->historyFilter = in_array($group, ['all', 'edit', 'publish', 'request', 'delete'], true) ? $group : 'all';
        $this->historyLimit = 10;
    }

    /**
     * Load additional history entries into the article timeline.
     */
    public function loadMoreHistory(): void
    {
        $this->resolveAuthorizedArticle();
        $this->historyLimit = min(100, $this->historyLimit + 10);
    }

    /**
     * Resolve and authorize viewing the requested article (including soft-deleted records).
     */
    public function mount(int $article): void
    {
        $this->articleId = $article;
        $this->resolveAuthorizedArticle();
    }

    /**
     * Publish this article immediately (Super Admin / Admin).
     */
    public function publishNow(): void
    {
        $this->runDetailAction('publish', function (User $actor, Article $record): void {
            $this->articleService->publish($actor, $record);
            $this->notifySuccess("Artikel \"{$record->title}\" berhasil diterbitkan.", 'Terbit');
        });
    }

    /**
     * Revert this published article back to draft (Super Admin / Admin).
     */
    public function unpublishArticle(): void
    {
        $this->runDetailAction('unpublish', function (User $actor, Article $record): void {
            $this->articleService->unpublish($actor, $record);
            $this->notifySuccess("Artikel \"{$record->title}\" dikembalikan ke draft (unpublish).", 'Batal Terbit');
        });
    }

    /**
     * Submit this draft article for admin review (Editor / Creator).
     */
    public function requestPublish(): void
    {
        $this->runDetailAction('requestPublish', function (User $actor, Article $record): void {
            $this->articleService->requestPublish($actor, $record);
            $this->notifySuccess("Artikel \"{$record->title}\" diajukan untuk review admin.", 'Pengajuan Terkirim');
        });
    }

    /**
     * Cancel a pending publication request and revert this article to draft (Editor / Creator).
     */
    public function cancelRequestPublish(): void
    {
        $this->runDetailAction('cancelRequestPublish', function (User $actor, Article $record): void {
            $this->articleService->cancelRequestPublish($actor, $record);
            $this->notifySuccess("Pengajuan publish untuk \"{$record->title}\" dibatalkan.", 'Pengajuan Dibatalkan');
        });
    }

    /**
     * Soft-delete this article and move it to the trash.
     */
    public function deleteArticle(): void
    {
        $this->runDetailAction('delete', function (User $actor, Article $record): void {
            $this->articleService->delete($actor, $record);
            $this->notifySuccess("Artikel \"{$record->title}\" dipindahkan ke tempat sampah.", 'Dipindahkan ke Sampah');
        });
    }

    /**
     * Restore this soft-deleted article from the trash.
     */
    public function restoreArticle(): void
    {
        $this->runDetailAction('restore', function (User $actor, Article $record): void {
            $this->articleService->restore($actor, $record);
            $this->notifySuccess("Artikel \"{$record->title}\" berhasil dipulihkan.", 'Dipulihkan');
        });
    }

    /**
     * Permanently delete this soft-deleted article and its stored media, then redirect to the trash list.
     */
    public function forceDeleteArticle(): void
    {
        [$actor, $record] = $this->resolveAuthorizedArticle();
        $this->statusMessage = '';
        $this->errorMessage = '';

        abort_unless(Gate::forUser($actor)->allows('forceDelete', $record), 403);

        $this->executeSafely(
            function () use ($actor, $record): void {
                $title = $record->title;
                $filesDeleted = $this->articleService->forceDelete($actor, $record);
                $fileInfo = $filesDeleted > 0 ? " beserta {$filesDeleted} berkas gambar" : '';

                session()->flash('article_status', "Artikel \"{$title}\"{$fileInfo} berhasil dihapus permanen.");
                $this->redirect(route('admin.articles.index', ['trash' => 'only']), navigate: true);
            },
            onError: function (string $message, string $title): void {
                $this->errorMessage = $message;
                $this->dispatch('swal-notify', icon: 'error', title: $title, text: $message);
            },
            source: __METHOD__,
        );
    }

    public function render(): View
    {
        [$actor, $record] = $this->resolveAuthorizedArticle();

        $coverUrl = $record->featured_image_path
            ? route('admin.articles.cover', ['article' => $record->id])
            : null;

        $renderedHtml = Article::renderSafeMarkdown($record->content);
        $wordCount = Article::countWords($record->content);
        $timeline = $this->activityLogService->getTimelineForSubject($record, $this->historyLimit, $this->historyFilter);

        return view('livewire.admin.articles.show', [
            'article' => $record,
            'actor' => $actor,
            'coverUrl' => $coverUrl,
            'renderedHtml' => $renderedHtml,
            'wordCount' => $wordCount,
            'historyItems' => $timeline['items'],
            'historyTotal' => $timeline['total'],
            'historyHasMore' => $timeline['has_more'],
            'canViewGlobalActivityLogs' => $actor->can(UserPermission::ViewActivityLogs->value),
            'canUpdate' => Gate::forUser($actor)->allows('update', $record),
            'canDelete' => Gate::forUser($actor)->allows('delete', $record),
            'canRestore' => Gate::forUser($actor)->allows('restore', $record),
            'canForceDelete' => Gate::forUser($actor)->allows('forceDelete', $record),
            'canRequestPublish' => Gate::forUser($actor)->allows('requestPublish', $record)
                && $record->status === ArticleStatus::Draft
                && ! $record->trashed(),
            'canCancelRequestPublish' => Gate::forUser($actor)->allows('cancelRequestPublish', $record)
                && $record->status === ArticleStatus::PendingReview
                && ! $record->trashed(),
            'canPublishNow' => Gate::forUser($actor)->allows('publish', $record)
                && $record->status !== ArticleStatus::Published
                && ! $record->trashed(),
            'canUnpublish' => Gate::forUser($actor)->allows('unpublish', $record)
                && $record->status === ArticleStatus::Published
                && ! $record->trashed(),
            'canPublish' => Gate::forUser($actor)->allows('publish', $record),
            'canRequestEdit' => Gate::forUser($actor)->allows('requestEdit', $record),
            'canRequestEditType' => Gate::forUser($actor)->allows('requestEdit', [$record, ArticleRequestType::Edit]),
            'canRequestUnpublishType' => Gate::forUser($actor)->allows('requestEdit', [$record, ArticleRequestType::Unpublish]),
            'canRequestDeleteType' => Gate::forUser($actor)->allows('requestEdit', [$record, ArticleRequestType::Delete]),
            'canCancelRequestEdit' => Gate::forUser($actor)->allows('cancelRequestEdit', $record),
            'canReviewEditRequest' => Gate::forUser($actor)->allows('reviewEditRequest', $record),
            'isLockedPublishedForCreator' => ! Gate::forUser($actor)->allows('update', $record)
                && ! Gate::forUser($actor)->allows('viewAll', Article::class)
                && ! Gate::forUser($actor)->allows('publish', $record)
                && $record->status === ArticleStatus::Published
                && ! $record->trashed(),
            'hasApprovedEditNotice' => $record->edit_request_status === ArticleEditRequestStatus::Approved
                && $record->status !== ArticleStatus::Published
                && ! $record->trashed(),
            'hasRejectedEditNotice' => $record->edit_request_status === ArticleEditRequestStatus::Rejected
                && $record->status === ArticleStatus::Published
                && ! $record->trashed(),
        ]);
    }

    /**
     * {@inheritDoc}
     */
    protected function resolveEditRequestActor(): User
    {
        [$actor] = $this->resolveAuthorizedArticle();

        return $actor;
    }

    /**
     * Fetch the article and enforce ArticlePolicy::view authorization.
     *
     * @return array{0: User, 1: Article}
     */
    private function resolveAuthorizedArticle(): array
    {
        /** @var User|null $actor */
        $actor = Auth::user();

        abort_unless($actor !== null && Gate::forUser($actor)->allows('viewAny', Article::class), 403);

        $record = $this->articleService->findByIdWithRelations($this->articleId);

        abort_if($record === null, 404);
        abort_unless(Gate::forUser($actor)->allows('view', $record), 403);

        return [$actor, $record];
    }

    /**
     * Shared guard wrapper for detail-page article actions.
     *
     * @param  callable(User, Article): void  $callback
     */
    private function runDetailAction(string $ability, callable $callback): void
    {
        [$actor, $record] = $this->resolveAuthorizedArticle();
        $this->statusMessage = '';
        $this->errorMessage = '';

        abort_unless(Gate::forUser($actor)->allows($ability, $record), 403);

        $this->executeSafely(
            fn () => $callback($actor, $record),
            onError: function (string $message, string $title): void {
                $this->errorMessage = $message;
                $this->dispatch('swal-notify', icon: 'error', title: $title, text: $message);
            },
            source: static::class.'::'.$ability,
        );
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
