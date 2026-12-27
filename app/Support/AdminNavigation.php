<?php

namespace App\Support;

use App\Enums\UserPermission;
use App\Models\User;
use App\Services\Article\ArticleContract;

class AdminNavigation
{
    /**
     * Build role- and permission-aware navigation sections for the admin sidebar.
     *
     * @return list<array{
     *     heading: string,
     *     items: list<array{
     *         label: string,
     *         route: ?string,
     *         active: bool,
     *         icon: string,
     *         badge: ?string,
     *     }>
     * }>
     */
    public static function sectionsFor(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $sections = [
            [
                'heading' => 'Utama',
                'items' => [
                    [
                        'label' => 'Dashboard',
                        'route' => 'admin.dashboard',
                        'active' => request()->routeIs('admin.dashboard'),
                        'icon' => 'home',
                        'badge' => null,
                    ],
                ],
            ],
            [
                'heading' => 'Editorial',
                'items' => array_values(array_filter([
                    $user->can(UserPermission::ViewArticles->value) ? [
                        'label' => 'Berita & Artikel',
                        'route' => 'admin.articles.index',
                        'active' => request()->routeIs('admin.articles.index', 'admin.articles.show', 'admin.articles.edit'),
                        'icon' => 'document',
                        'badge' => null,
                    ] : null,
                    $user->can(UserPermission::CreateArticles->value) ? [
                        'label' => 'Tulis Artikel',
                        'route' => 'admin.articles.create',
                        'active' => request()->routeIs('admin.articles.create'),
                        'icon' => 'file-plus',
                        'badge' => null,
                    ] : null,
                    $user->can(UserPermission::ViewCategories->value) ? [
                        'label' => 'Kategori Artikel',
                        'route' => 'admin.categories.index',
                        'active' => request()->routeIs('admin.categories.*'),
                        'icon' => 'tag',
                        'badge' => null,
                    ] : null,
                    $user->can(UserPermission::PublishArticles->value) ? (static function () use ($user): array {
                        $pendingReviewCount = app(ArticleContract::class)->countPendingReviewQueue($user);

                        return [
                            'label' => 'Review & Terbit',
                            'route' => 'admin.articles.reviews',
                            'active' => request()->routeIs('admin.articles.reviews'),
                            'icon' => 'check',
                            'badge' => $pendingReviewCount > 0 ? (string) $pendingReviewCount : null,
                        ];
                    })() : null,
                ])),
            ],
        ];

        $adminItems = array_values(array_filter([
            $user->can(UserPermission::ViewUsers->value) ? [
                'label' => 'Manajemen User',
                'route' => 'admin.users.index',
                'active' => request()->routeIs('admin.users.*'),
                'icon' => 'users',
                'badge' => null,
            ] : null,
            $user->can(UserPermission::ManageRoles->value) ? [
                'label' => 'Role & Izin',
                'route' => 'admin.roles.index',
                'active' => request()->routeIs('admin.roles.*'),
                'icon' => 'shield',
                'badge' => null,
            ] : null,
            $user->can(UserPermission::ViewActivityLogs->value) ? [
                'label' => 'Log Aktivitas',
                'route' => 'admin.activity-logs.index',
                'active' => request()->routeIs('admin.activity-logs.*'),
                'icon' => 'activity',
                'badge' => null,
            ] : null,
            $user->can(UserPermission::ViewAds->value) ? [
                'label' => 'Manajemen Iklan',
                'route' => 'admin.advertisements.index',
                'active' => request()->routeIs('admin.advertisements.*'),
                'icon' => 'megaphone',
                'badge' => null,
            ] : null,
            $user->can(UserPermission::ViewSettings->value) ? [
                'label' => 'Konfigurasi Website',
                'route' => 'admin.settings.index',
                'active' => request()->routeIs('admin.settings.*'),
                'icon' => 'settings',
                'badge' => null,
            ] : null,
        ]));

        if ($adminItems !== []) {
            $sections[] = [
                'heading' => 'Administrasi',
                'items' => $adminItems,
            ];
        }

        $sections[] = [
            'heading' => 'Akun',
            'items' => [
                [
                    'label' => 'Profil Saya',
                    'route' => 'admin.profile',
                    'active' => request()->routeIs('admin.profile'),
                    'icon' => 'user',
                    'badge' => null,
                ],
            ],
        ];

        return array_values(array_filter($sections, fn (array $section): bool => $section['items'] !== []));
    }
}
