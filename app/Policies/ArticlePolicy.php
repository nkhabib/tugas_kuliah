<?php

namespace App\Policies;

use App\Enums\ArticleEditRequestStatus;
use App\Enums\ArticleRequestType;
use App\Enums\ArticleStatus;
use App\Enums\UserPermission;
use App\Models\Article;
use App\Models\User;

class ArticlePolicy
{
    /**
     * Determine whether the user can access the article management listing.
     */
    public function viewAny(User $user): bool
    {
        return $user->can(UserPermission::ViewArticles->value);
    }

    /**
     * Determine whether the user can see articles authored by any user.
     */
    public function viewAll(User $user): bool
    {
        return $user->can(UserPermission::ViewAllArticles->value);
    }

    /**
     * Determine whether the user can view a specific article (including its detail and private cover).
     */
    public function view(User $user, Article $article): bool
    {
        return $this->viewAny($user) && $this->canAccessRecord($user, $article);
    }

    /**
     * Determine whether the user can create new articles.
     */
    public function create(User $user): bool
    {
        return $user->can(UserPermission::CreateArticles->value);
    }

    /**
     * Determine whether the user can edit a specific article.
     * Scoped creators cannot edit published articles until an admin approves their edit request.
     */
    public function update(User $user, Article $article): bool
    {
        if (! $user->can(UserPermission::EditArticles->value) || ! $this->canAccessRecord($user, $article)) {
            return false;
        }

        if ($this->isCreatorScoped($user) && $article->status === ArticleStatus::Published) {
            return false;
        }

        return true;
    }

    /**
     * Determine whether a scoped creator can request edit, unpublish, or delete for their published article.
     */
    public function requestEdit(User $user, Article $article, ?ArticleRequestType $type = null): bool
    {
        if (
            ! $this->isCreatorScoped($user)
            || ! $this->canAccessRecord($user, $article)
            || $article->status !== ArticleStatus::Published
            || $article->trashed()
            || $article->edit_request_status === ArticleEditRequestStatus::Pending
        ) {
            return false;
        }

        if ($type !== null) {
            return $user->can($type->permission()->value);
        }

        foreach (ArticleRequestType::cases() as $case) {
            if ($user->can($case->permission()->value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether a scoped creator can cancel their pending request.
     */
    public function cancelRequestEdit(User $user, Article $article): bool
    {
        return $this->isCreatorScoped($user)
            && $user->can($article->effectiveRequestType()->permission()->value)
            && $this->canAccessRecord($user, $article)
            && $article->status === ArticleStatus::Published
            && ! $article->trashed()
            && $article->edit_request_status === ArticleEditRequestStatus::Pending;
    }

    /**
     * Determine whether an admin/super-admin can approve or reject a pending edit request.
     */
    public function reviewEditRequest(User $user, Article $article): bool
    {
        return $user->can(UserPermission::PublishArticles->value)
            && ! $article->trashed()
            && $article->status === ArticleStatus::Published
            && $article->edit_request_status === ArticleEditRequestStatus::Pending;
    }

    /**
     * Determine whether the user can delete a specific article.
     * Scoped creators cannot delete published articles; only admins may delete them.
     */
    public function delete(User $user, Article $article): bool
    {
        if (! $user->can(UserPermission::DeleteArticles->value) || ! $this->canAccessRecord($user, $article)) {
            return false;
        }

        if ($this->isCreatorScoped($user) && $article->status === ArticleStatus::Published) {
            return false;
        }

        return true;
    }

    /**
     * Determine whether the user can restore a soft-deleted article.
     */
    public function restore(User $user, Article $article): bool
    {
        return $this->delete($user, $article);
    }

    /**
     * Determine whether the user can permanently delete a soft-deleted article and its stored media.
     */
    public function forceDelete(User $user, Article $article): bool
    {
        return $this->delete($user, $article);
    }

    /**
     * Determine whether the user can request publication approval for a specific article.
     * Users who can already publish directly (Super Admin / Admin) use publish instead.
     */
    public function requestPublish(User $user, Article $article): bool
    {
        return $user->can(UserPermission::RequestPublishArticles->value)
            && ! $user->can(UserPermission::PublishArticles->value)
            && $this->canAccessRecord($user, $article);
    }

    /**
     * Determine whether the user can cancel a pending publication request.
     */
    public function cancelRequestPublish(User $user, Article $article): bool
    {
        return $this->requestPublish($user, $article);
    }

    /**
     * Determine whether the user can publish articles directly.
     */
    public function publish(User $user, Article $article): bool
    {
        return $user->can(UserPermission::PublishArticles->value);
    }

    /**
     * Determine whether the user can unpublish a published article back to draft.
     */
    public function unpublish(User $user, Article $article): bool
    {
        return $this->publish($user, $article);
    }

    /**
     * Identify users scoped to their own articles who cannot publish directly (Creators).
     */
    private function isCreatorScoped(User $user): bool
    {
        return ! $this->viewAll($user) && ! $user->can(UserPermission::PublishArticles->value);
    }

    /**
     * Enforce ownership scoping when the user does not hold articles.view_all.
     */
    private function canAccessRecord(User $user, Article $article): bool
    {
        return $this->viewAll($user) || $article->author_id === $user->id;
    }
}
