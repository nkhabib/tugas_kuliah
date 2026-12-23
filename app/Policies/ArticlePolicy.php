<?php

namespace App\Policies;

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
     */
    public function update(User $user, Article $article): bool
    {
        return $user->can(UserPermission::EditArticles->value) && $this->canAccessRecord($user, $article);
    }

    /**
     * Determine whether the user can delete a specific article.
     */
    public function delete(User $user, Article $article): bool
    {
        return $user->can(UserPermission::DeleteArticles->value) && $this->canAccessRecord($user, $article);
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
     * Enforce ownership scoping when the user does not hold articles.view_all.
     */
    private function canAccessRecord(User $user, Article $article): bool
    {
        return $this->viewAll($user) || $article->author_id === $user->id;
    }
}
