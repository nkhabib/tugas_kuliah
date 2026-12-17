<?php

namespace App\Enums;

enum UserPermission: string
{
    case ViewArticles = 'articles.view';
    case CreateArticles = 'articles.create';
    case EditArticles = 'articles.edit';
    case DeleteArticles = 'articles.delete';
    case PublishArticles = 'articles.publish';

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
