<?php

namespace App\Livewire\Admin\Articles\Concerns;

use App\Enums\ArticleRequestType;
use App\Models\Article;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

trait ManagesEditRequests
{
    public ?int $editRequestArticleId = null;

    public string $editRequestArticleTitle = '';

    public string $editRequestType = 'edit';

    public string $editRequestReason = '';

    public ?int $reviewEditArticleId = null;

    public string $reviewEditArticleTitle = '';

    public string $reviewEditRequestType = 'edit';

    public string $reviewEditRequesterName = '';

    public string $reviewEditRequestedAt = '';

    public string $reviewEditReason = '';

    public string $reviewRejectionReason = '';

    /**
     * Open the creator modal to request edit, unpublish, or delete for a published article.
     */
    public function openEditRequestModal(int $articleId, string $type = 'edit'): void
    {
        $requestType = ArticleRequestType::tryFrom($type) ?? ArticleRequestType::Edit;
        $actor = $this->resolveEditRequestActor();
        $article = $this->findAuthorizedEditRequestArticle($actor, $articleId, 'requestEdit', $requestType);

        $this->resetValidation();
        $this->editRequestArticleId = $article->id;
        $this->editRequestArticleTitle = $article->title;
        $this->editRequestType = $requestType->value;
        $this->editRequestReason = '';
    }

    /**
     * Submit an edit, unpublish, or delete request for a published article to admin review.
     */
    public function submitEditRequest(): void
    {
        abort_if($this->editRequestArticleId === null, 404);

        $requestType = ArticleRequestType::tryFrom($this->editRequestType) ?? ArticleRequestType::Edit;
        $actor = $this->resolveEditRequestActor();
        $article = $this->findAuthorizedEditRequestArticle($actor, $this->editRequestArticleId, 'requestEdit', $requestType);

        $validated = $this->validate([
            'editRequestReason' => ['nullable', 'string', 'max:500'],
        ], [
            'editRequestReason.max' => 'Alasan pengajuan maksimal 500 karakter.',
        ]);

        $this->resetEditRequestFeedback();

        $this->executeSafely(
            function () use ($actor, $article, $validated, $requestType): void {
                $updated = $this->articleService->requestEdit(
                    $actor,
                    $article,
                    $validated['editRequestReason'] ?? null,
                    $requestType,
                );
                $this->closeEditRequestModals();
                $this->notifySuccess(
                    "Pengajuan {$requestType->label()} untuk \"{$updated->title}\" berhasil dikirim ke admin.",
                    'Pengajuan Terkirim',
                );
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: static::class.'::submitEditRequest',
        );
    }

    /**
     * Cancel a pending edit, unpublish, or delete request on a published article.
     */
    public function cancelRequestEdit(int $articleId): void
    {
        $actor = $this->resolveEditRequestActor();
        $article = $this->findAuthorizedEditRequestArticle($actor, $articleId, 'cancelRequestEdit');
        $type = $article->effectiveRequestType();
        $this->resetEditRequestFeedback();

        $this->executeSafely(
            function () use ($actor, $article, $type): void {
                $updated = $this->articleService->cancelRequestEdit($actor, $article);
                $this->closeEditRequestModals();
                $this->notifySuccess(
                    "Pengajuan {$type->label()} untuk \"{$updated->title}\" dibatalkan.",
                    'Pengajuan Dibatalkan',
                );
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: static::class.'::cancelRequestEdit',
        );
    }

    /**
     * Open the admin review modal for a pending edit, unpublish, or delete request.
     */
    public function openReviewEditRequestModal(int $articleId): void
    {
        $actor = $this->resolveEditRequestActor();
        $article = $this->findAuthorizedEditRequestArticle($actor, $articleId, 'reviewEditRequest');
        $type = $article->effectiveRequestType();

        $this->resetValidation();
        $this->reviewEditArticleId = $article->id;
        $this->reviewEditArticleTitle = $article->title;
        $this->reviewEditRequestType = $type->value;
        $this->reviewEditRequesterName = $article->editRequester?->name ?? $article->author?->name ?? 'Creator';
        $this->reviewEditRequestedAt = $article->edit_requested_at?->format('d M Y H:i') ?? '—';
        $this->reviewEditReason = (string) ($article->edit_request_reason ?? '');
        $this->reviewRejectionReason = '';
    }

    /**
     * Approve a pending request: Edit/Unpublish revert to Draft, Delete moves to Trash.
     */
    public function approveEditRequest(?int $articleId = null): void
    {
        $targetId = $articleId ?? $this->reviewEditArticleId;
        abort_if($targetId === null, 404);

        $actor = $this->resolveEditRequestActor();
        $article = $this->findAuthorizedEditRequestArticle($actor, $targetId, 'reviewEditRequest');
        $type = $article->effectiveRequestType();
        $this->resetEditRequestFeedback();

        $this->executeSafely(
            function () use ($actor, $article, $type): void {
                $updated = $this->articleService->approveEditRequest($actor, $article);
                $this->closeEditRequestModals();

                $message = match ($type) {
                    ArticleRequestType::Edit => "Pengajuan edit untuk \"{$updated->title}\" disetujui. Artikel dikembalikan ke Draft agar dapat diedit dan diajukan publish kembali.",
                    ArticleRequestType::Unpublish => "Pengajuan unpublish untuk \"{$updated->title}\" disetujui. Artikel dikembalikan ke Draft.",
                    ArticleRequestType::Delete => "Pengajuan hapus untuk \"{$updated->title}\" disetujui. Artikel dipindahkan ke Tempat Sampah.",
                };

                $this->notifySuccess($message, $type->approvedBadge());
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: static::class.'::approveEditRequest',
        );
    }

    /**
     * Reject a pending request while keeping the article published.
     */
    public function rejectEditRequest(): void
    {
        abort_if($this->reviewEditArticleId === null, 404);

        $actor = $this->resolveEditRequestActor();
        $article = $this->findAuthorizedEditRequestArticle($actor, $this->reviewEditArticleId, 'reviewEditRequest');
        $type = $article->effectiveRequestType();

        $validated = $this->validate([
            'reviewRejectionReason' => ['nullable', 'string', 'max:500'],
        ], [
            'reviewRejectionReason.max' => 'Catatan penolakan maksimal 500 karakter.',
        ]);

        $this->resetEditRequestFeedback();

        $this->executeSafely(
            function () use ($actor, $article, $validated, $type): void {
                $updated = $this->articleService->rejectEditRequest(
                    $actor,
                    $article,
                    $validated['reviewRejectionReason'] ?? null,
                );
                $this->closeEditRequestModals();
                $this->notifySuccess(
                    "Pengajuan {$type->label()} untuk \"{$updated->title}\" ditolak. Artikel tetap berstatus Terbit.",
                    $type->rejectedBadge(),
                );
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: static::class.'::rejectEditRequest',
        );
    }

    /**
     * Reset and close both request modals.
     */
    public function closeEditRequestModals(): void
    {
        $this->reset([
            'editRequestArticleId',
            'editRequestArticleTitle',
            'editRequestReason',
            'reviewEditArticleId',
            'reviewEditArticleTitle',
            'reviewEditRequesterName',
            'reviewEditRequestedAt',
            'reviewEditReason',
            'reviewRejectionReason',
        ]);
        $this->editRequestType = ArticleRequestType::Edit->value;
        $this->reviewEditRequestType = ArticleRequestType::Edit->value;
        $this->resetValidation();
    }

    /**
     * Retrieve the article and enforce the requested edit-request policy ability.
     */
    private function findAuthorizedEditRequestArticle(User $actor, int $articleId, string $ability, ?ArticleRequestType $type = null): Article
    {
        $article = $this->articleService->findByIdWithRelations($articleId);

        abort_if($article === null, 404);
        $arguments = $type !== null ? [$article, $type] : $article;
        abort_unless(Gate::forUser($actor)->allows($ability, $arguments), 403);

        return $article;
    }

    /**
     * Clear status and error message banners before executing an edit-request transition.
     */
    private function resetEditRequestFeedback(): void
    {
        $this->statusMessage = '';
        $this->errorMessage = '';
    }

    /**
     * Resolve the currently authorized actor for edit-request actions.
     */
    abstract protected function resolveEditRequestActor(): User;
}
