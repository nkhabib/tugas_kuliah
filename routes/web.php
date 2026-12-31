<?php

use App\Enums\SocialProvider;
use App\Http\Controllers\Admin\ArticleMediaController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\Member\MemberAuthController;
use App\Http\Controllers\Member\MemberEmailVerificationController;
use App\Http\Controllers\Member\SocialAuthController;
use App\Http\Controllers\PublicAdvertisementController;
use App\Http\Controllers\PublicArticleMediaController;
use App\Http\Controllers\SiteAssetController;
use App\Http\Controllers\SitemapController;
use App\Livewire\Admin\ActivityLogs;
use App\Livewire\Admin\Advertisements;
use App\Livewire\Admin\Articles\Create as ArticleCreate;
use App\Livewire\Admin\Articles\Edit as ArticleEdit;
use App\Livewire\Admin\Articles\Index as ArticleIndex;
use App\Livewire\Admin\Articles\Reviews as ArticleReviews;
use App\Livewire\Admin\Articles\Show as ArticleShow;
use App\Livewire\Admin\Auth\Login;
use App\Livewire\Admin\Auth\ResetPassword;
use App\Livewire\Admin\Categories;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Profile;
use App\Livewire\Admin\RolePermissions;
use App\Livewire\Admin\Settings;
use App\Livewire\Admin\Users;
use App\Livewire\Member\Auth\Login as MemberLogin;
use App\Livewire\Member\Auth\Register as MemberRegister;
use App\Livewire\Member\Auth\VerifyEmail as MemberVerifyEmail;
use App\Livewire\Member\Dashboard as MemberDashboard;
use Illuminate\Support\Facades\Route;

// Public pages (rate-limited: max 20 requests/minute per user or IP).
Route::middleware('throttle:web-pages')->group(function (): void {
    Route::get('/', [HomeController::class, 'index'])
        ->name('home');

    Route::get('/artikel/{slug}', [HomeController::class, 'show'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('articles.show');

    Route::get('/kebijakan-privasi', [LegalPageController::class, 'privacyPolicy'])
        ->name('legal.privacy');

    Route::get('/hapus-data', [LegalPageController::class, 'dataDeletion'])
        ->name('legal.data-deletion');

    Route::get('/ads/{advertisement}/click', [PublicAdvertisementController::class, 'click'])
        ->whereNumber('advertisement')
        ->name('ads.click');
});

// Search engine crawler endpoints excluded from page rate-limiting so crawlers never hit 429.
Route::get('/sitemap.xml', [SitemapController::class, 'index'])
    ->name('sitemap');

Route::get('/robots.txt', [SitemapController::class, 'robots'])
    ->name('robots');

// Public binary media/assets are excluded from the 20/min page quota so pages with many images never break.
Route::get('/articles/{article}/cover', [PublicArticleMediaController::class, 'cover'])
    ->whereNumber('article')
    ->name('articles.cover.public');

Route::get('/articles/{article}/media/{filename}', [PublicArticleMediaController::class, 'media'])
    ->whereNumber('article')
    ->where('filename', 'inline-[0-9a-f\-]+\.(png|jpg|jpeg|webp)')
    ->name('articles.media.public');

Route::get('/site-assets/{asset}', [SiteAssetController::class, 'show'])
    ->whereIn('asset', ['logo', 'logo_dark', 'icon'])
    ->name('site-assets.show');

Route::get('/ads/{advertisement}/banner', [PublicAdvertisementController::class, 'banner'])
    ->whereNumber('advertisement')
    ->name('ads.banner');

// Member authentication & Passport SSO pages (strictly separated from /khabib admin guard).
Route::prefix('member')->name('member.')->middleware('security.headers')->group(function (): void {
    Route::middleware(['guest:member', 'throttle:web-pages'])->group(function (): void {
        Route::get('/login', MemberLogin::class)->name('login');
        Route::get('/register', MemberRegister::class)->name('register');
    });

    Route::middleware(['throttle:web-pages'])->group(function (): void {
        Route::get('/email/verify/{id}/{hash}', [MemberEmailVerificationController::class, 'verify'])
            ->whereNumber('id')
            ->where('hash', '[a-f0-9]{40}')
            ->middleware('signed')
            ->name('verification.verify');

        Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
            ->whereIn('provider', SocialProvider::values())
            ->name('social.redirect');

        Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
            ->whereIn('provider', SocialProvider::values())
            ->name('social.callback');
    });

    Route::middleware(['auth:member', 'throttle:web-pages'])->group(function (): void {
        Route::get('/verify-email', MemberVerifyEmail::class)->name('verification.notice');
        Route::get('/dashboard', MemberDashboard::class)
            ->middleware('member.verified')
            ->name('dashboard');
        Route::post('/logout', [MemberAuthController::class, 'logout'])->name('logout');
    });
});

Route::prefix('khabib')->name('admin.')->middleware('security.headers')->group(function (): void {
    Route::middleware(['guest', 'throttle:web-pages'])->group(function (): void {
        Route::get('/login', Login::class)->name('login');
        Route::get('/forgot-password', Login::class)
            ->defaults('initialMode', 'forgot')
            ->name('password.request');
        Route::get('/reset-password/{token}', ResetPassword::class)
            ->middleware('signed')
            ->name('password.reset');
    });

    Route::middleware(['auth', 'auth.session', 'admin.role'])->group(function (): void {
        // Admin pages (rate-limited: max 20 requests/minute per user or IP address).
        Route::middleware('throttle:web-pages')->group(function (): void {
            Route::get('/dashboard', Dashboard::class)->name('dashboard');
            Route::get('/profile', Profile::class)->name('profile');
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

            Route::middleware('permission:articles.view')->group(function (): void {
                Route::get('/articles', ArticleIndex::class)->name('articles.index');
            });

            Route::middleware('permission:articles.create')->group(function (): void {
                Route::get('/articles/create', ArticleCreate::class)->name('articles.create');
            });

            Route::middleware('permission:articles.publish')->group(function (): void {
                Route::get('/articles/reviews', ArticleReviews::class)->name('articles.reviews');
            });

            Route::middleware('permission:articles.edit')->group(function (): void {
                Route::get('/articles/{article}/edit', ArticleEdit::class)
                    ->whereNumber('article')
                    ->name('articles.edit');
            });

            Route::middleware('permission:articles.view')->group(function (): void {
                Route::get('/articles/{article}', ArticleShow::class)
                    ->whereNumber('article')
                    ->name('articles.show');
            });

            Route::middleware('permission:articles.create|articles.edit')->group(function (): void {
                Route::post('/article-media', [ArticleMediaController::class, 'store'])
                    ->name('articles.media.store');
            });

            Route::middleware('permission:categories.view')->group(function (): void {
                Route::get('/categories', Categories::class)->name('categories.index');
            });

            Route::middleware('permission:users.view')->group(function (): void {
                Route::get('/users', Users::class)->name('users.index');
            });

            Route::middleware('permission:roles.manage')->group(function (): void {
                Route::get('/roles-permissions', RolePermissions::class)->name('roles.index');
            });

            Route::middleware('permission:activity_logs.view')->group(function (): void {
                Route::get('/activity-logs', ActivityLogs::class)->name('activity-logs.index');
            });

            Route::middleware('permission:ads.view')->group(function (): void {
                Route::get('/advertisements', Advertisements::class)->name('advertisements.index');
            });

            Route::middleware('permission:settings.view')->group(function (): void {
                Route::get('/settings', Settings::class)->name('settings.index');
            });
        });

        // Private admin media streaming excluded from the 20/min page quota.
        Route::middleware('permission:articles.view')->group(function (): void {
            Route::get('/articles/{article}/cover', [ArticleMediaController::class, 'cover'])
                ->whereNumber('article')
                ->withTrashed()
                ->name('articles.cover');
        });

        Route::middleware('permission:articles.view|articles.create|articles.edit|articles.publish')->group(function (): void {
            Route::get('/article-media/{filename}', [ArticleMediaController::class, 'show'])
                ->where('filename', 'inline-[0-9a-f\-]+\.(png|jpg|jpeg|webp)')
                ->name('articles.media.show');
        });
    });
});
