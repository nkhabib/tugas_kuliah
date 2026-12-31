<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\EnsureMemberEmailVerified;
use App\Listeners\LogAuthActivity;
use App\Models\User;
use App\Services\Advertisement\AdvertisementContract;
use App\Services\SiteSetting\SiteSettingContract;
use App\Support\ActivityLogSanitizer;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View as BladeView;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use SocialiteProviders\Discord\Provider as DiscordProvider;
use SocialiteProviders\Instagram\Provider as InstagramProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use Spatie\Activitylog\Actions\LogActivityAction;
use Spatie\Activitylog\Contracts\Activity as ActivityContract;
use Spatie\Activitylog\Facades\Activity;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Service bindings are declared via #[Bind] attributes on each Contract interface.
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function (Authenticatable $user, string $ability): ?bool {
            // Workflow state and role-exclusion abilities must always run through ArticlePolicy
            // so Super Admin never sees bogus "Pengajuan Edit" banners/buttons on non-pending articles.
            if (in_array($ability, [
                'requestPublish',
                'cancelRequestPublish',
                'requestEdit',
                'cancelRequestEdit',
                'reviewEditRequest',
            ], true)) {
                return null;
            }

            return $user instanceof User && $user->hasRole(UserRole::SuperAdmin) ? true : null;
        });

        $persistentPassportPath = storage_path('app/private/passport');
        if (is_file($persistentPassportPath.'/oauth-private.key') || ! is_file(storage_path('oauth-private.key'))) {
            Passport::loadKeysFrom($persistentPassportPath);
        }

        Passport::tokensExpireIn(now()->addMinutes(15));
        Passport::refreshTokensExpireIn(now()->addDays(30));
        Passport::personalAccessTokensExpireIn(now()->addDays(30));
        Passport::tokensCan([
            'member:read' => 'Membaca profil dan status akun member.',
            'member:write' => 'Memperbarui profil akun member.',
        ]);
        Passport::setDefaultScope(['member:read']);
        Passport::authorizationView('member.oauth.authorize');

        Event::listen(static function (SocialiteWasCalled $event): void {
            $event->extendSocialite('discord', DiscordProvider::class);
            $event->extendSocialite('instagram', InstagramProvider::class);
        });

        LogActivityAction::clearBeforeLoggingCallbacks();
        Activity::beforeLogging(static function (ActivityContract $activity): void {
            ActivityLogSanitizer::apply($activity);
        });

        Event::subscribe(LogAuthActivity::class);

        View::composer(['welcome', 'articles.show', 'layouts.public', 'layouts.app', 'layouts.auth', 'layouts.member', 'components.admin.sidebar', 'member.oauth.authorize'], function (BladeView $view): void {
            $view->with('siteSettings', app(SiteSettingContract::class)->get());
        });

        View::composer(['welcome', 'articles.show', 'layouts.public'], function (BladeView $view): void {
            $view->with('adSlots', app(AdvertisementContract::class)->getActiveSlotsForHomepage());
        });

        Livewire::addPersistentMiddleware([
            AuthenticateSession::class,
            EnsureAdminRole::class,
            EnsureMemberEmailVerified::class,
            RoleMiddleware::class,
            PermissionMiddleware::class,
            RoleOrPermissionMiddleware::class,
        ]);

        Password::defaults(fn (): Password => Password::min(8)->letters()->numbers());

        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            $minutes = (int) config('auth.passwords.users.expire', 15);
            $appUrl = rtrim((string) config('app.url'), '/');

            if ($appUrl === '') {
                return URL::temporarySignedRoute(
                    'admin.password.reset',
                    now()->addMinutes($minutes),
                    [
                        'token' => $token,
                        'email' => $user->getEmailForPasswordReset(),
                    ],
                );
            }

            $scheme = parse_url($appUrl, PHP_URL_SCHEME);

            URL::forceRootUrl($appUrl);

            if (is_string($scheme) && $scheme !== '') {
                URL::forceScheme($scheme);
            }

            try {
                return URL::temporarySignedRoute(
                    'admin.password.reset',
                    now()->addMinutes($minutes),
                    [
                        'token' => $token,
                        'email' => $user->getEmailForPasswordReset(),
                    ],
                );
            } finally {
                URL::forceRootUrl(null);
                URL::forceScheme(null);
            }
        });

        RateLimiter::for('web-pages', function (Request $request): Limit {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->getAuthIdentifier()
                : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('admin-login', function (Request $request): Limit {
            $email = Str::transliterate(Str::lower((string) $request->input('email', '')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('admin-forgot-password', function (Request $request): Limit {
            $email = Str::transliterate(Str::lower((string) $request->input('email', '')));

            return Limit::perMinute(3)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('member-auth', function (Request $request): Limit {
            $email = Str::transliterate(Str::lower((string) $request->input('email', '')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });
    }
}
