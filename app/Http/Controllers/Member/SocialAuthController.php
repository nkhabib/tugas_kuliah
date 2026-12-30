<?php

namespace App\Http\Controllers\Member;

use App\Enums\SocialProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\SocialCallbackRequest;
use App\Http\Requests\Member\SocialRedirectRequest;
use App\Services\MemberAuth\MemberAuthContract;
use App\Support\ErrorLogger;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class SocialAuthController extends Controller
{
    public function __construct(
        protected MemberAuthContract $memberAuthService,
    ) {}

    /**
     * Redirect the member to the selected OAuth social login provider.
     */
    public function redirect(SocialRedirectRequest $request): SymfonyRedirectResponse
    {
        $validated = $request->validated();
        $provider = SocialProvider::from($validated['provider']);

        if (! $provider->isEnabled()) {
            return redirect()
                ->route(auth('member')->check() ? 'member.dashboard' : 'member.login')
                ->with('error', "Login dengan {$provider->label()} sedang dinonaktifkan sementara.");
        }

        if (! $provider->isConfigured()) {
            return redirect()
                ->route('member.login')
                ->with('error', "Login dengan {$provider->label()} belum dikonfigurasi pada server ini.");
        }

        return ErrorLogger::run(
            callback: static function () use ($provider): SymfonyRedirectResponse {
                $driver = Socialite::driver($provider->driverName());

                if (method_exists($driver, 'redirectUrl')) {
                    $driver->redirectUrl($provider->redirectUri());
                }

                return match ($provider) {
                    SocialProvider::Google => $driver
                        ->scopes(['openid', 'profile', 'email'])
                        ->with(['prompt' => 'select_account'])
                        ->redirect(),
                    SocialProvider::GitHub => $driver->scopes(['read:user', 'user:email'])->redirect(),
                    SocialProvider::Discord => (method_exists($driver, 'withConsent') ? $driver->withConsent() : $driver)
                        ->scopes(['identify', 'email'])
                        ->redirect(),
                    SocialProvider::LinkedIn => $driver->scopes(['openid', 'profile', 'email'])->redirect(),
                    SocialProvider::Facebook => $driver->scopes(['public_profile', 'email'])->redirect(),
                    SocialProvider::Instagram => $driver->redirect(),
                };
            },
            onError: static fn (): RedirectResponse => redirect()
                ->route('member.login')
                ->with('error', "Tidak dapat menghubungkan ke {$provider->label()} saat ini. Silakan coba kembali."),
            function: __METHOD__,
        );
    }

    /**
     * Handle the OAuth callback from the selected social login provider.
     */
    public function callback(SocialCallbackRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $provider = SocialProvider::from($validated['provider']);

        if (! $provider->isEnabled()) {
            return redirect()
                ->route(auth('member')->check() ? 'member.dashboard' : 'member.login')
                ->with('error', "Login dengan {$provider->label()} sedang dinonaktifkan sementara.");
        }

        if (! empty($validated['error'])) {
            return redirect()
                ->route('member.login')
                ->with('error', "Proses masuk dengan {$provider->label()} dibatalkan atau gagal.");
        }

        if (! $provider->isConfigured()) {
            return redirect()
                ->route('member.login')
                ->with('error', "Login dengan {$provider->label()} belum dikonfigurasi pada server ini.");
        }

        return ErrorLogger::run(
            callback: function () use ($provider): RedirectResponse {
                $driver = Socialite::driver($provider->driverName());

                if (method_exists($driver, 'redirectUrl')) {
                    $driver->redirectUrl($provider->redirectUri());
                }

                if ($provider === SocialProvider::Facebook && method_exists($driver, 'fields')) {
                    $driver->fields(['id', 'name', 'email', 'picture.width(512)']);
                }

                $socialUser = $driver->user();
                $member = $this->memberAuthService->loginOrRegisterFromSocial($provider, $socialUser);

                if ($member->email !== null && ! $member->hasVerifiedEmail()) {
                    return redirect()->route('member.verification.notice');
                }

                return redirect()->intended(route('member.dashboard'));
            },
            onDomainError: static fn (InvalidArgumentException $exception): RedirectResponse => redirect()
                ->route('member.login')
                ->with('error', $exception->getMessage()),
            onError: static fn (): RedirectResponse => redirect()
                ->route('member.login')
                ->with('error', "Gagal memverifikasi akun {$provider->label()}. Silakan coba masuk kembali."),
            function: __METHOD__,
        );
    }
}
