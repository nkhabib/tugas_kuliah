<?php

namespace App\Enums;

enum UserPermission: string
{
    case ViewArticles = 'articles.view';
    case ViewAllArticles = 'articles.view_all';
    case CreateArticles = 'articles.create';
    case EditArticles = 'articles.edit';
    case DeleteArticles = 'articles.delete';
    case RequestPublishArticles = 'articles.request_publish';
    case RequestEditArticles = 'articles.request_edit';
    case RequestUnpublishArticles = 'articles.request_unpublish';
    case RequestDeleteArticles = 'articles.request_delete';
    case PublishArticles = 'articles.publish';
    case ViewCategories = 'categories.view';
    case CreateCategories = 'categories.create';
    case EditCategories = 'categories.edit';
    case DeleteCategories = 'categories.delete';
    case ViewUsers = 'users.view';
    case CreateUsers = 'users.create';
    case EditUsers = 'users.edit';
    case DeleteUsers = 'users.delete';
    case ManageUsers = 'users.manage';
    case ManageRoles = 'roles.manage';
    case ViewActivityLogs = 'activity_logs.view';
    case ViewSettings = 'settings.view';
    case EditSettings = 'settings.edit';
    case ViewAds = 'ads.view';
    case CreateAds = 'ads.create';
    case EditAds = 'ads.edit';
    case DeleteAds = 'ads.delete';

    /**
     * Get all permission values.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
