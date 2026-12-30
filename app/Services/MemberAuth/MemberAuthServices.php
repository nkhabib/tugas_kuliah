<?php

namespace App\Services\MemberAuth;

use App\Enums\SocialProvider;
use App\Models\Member;
use App\Models\MemberSocialAccount;
use App\Support\EmailVerificationLimiter;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Laravel\Socialite\Contracts\User as SocialiteUser;

class MemberAuthServices implements MemberAuthContract
{
    /**
     * {@inheritDoc}
     */
    public function register(array $data): Member
    {
        $email = Str::lower(trim($data['email']));
        $name = trim($data['name']);

        if (Member::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Email ini sudah terdaftar sebagai member.',
            ]);
        }

        return DB::transaction(static function () use ($name, $email, $data): Member {
            $member = Member::query()->create([
                'name' => $name,
                'email' => $email,
                'email_verified_at' => null,
                'password' => $data['password'],
                'sso_provider' => 'passport',
                'is_active' => true,
            ]);

            $member->sendEmailVerificationNotification();
            EmailVerificationLimiter::recordSend($email);

            activity('member_auth')
                ->event('registered')
                ->performedOn($member)
                ->causedBy($member)
                ->withProperties([
                    'email' => $member->email,
                    'provider' => 'passport',
                ])
                ->log('Registered a new member account.');

            activity('member_auth')
                ->event('verification_sent')
                ->performedOn($member)
                ->causedBy($member)
                ->withProperties([
                    'email' => $member->email,
                    'daily_count' => EmailVerificationLimiter::dailyCount($email),
                ])
                ->log('Sent email verification link to member.');

            return $member;
        });
    }

    /**
     * {@inheritDoc}
     */
    public function resendVerificationEmail(Member $member): void
    {
        $email = $member->email;

        if ($email === null || trim($email) === '') {
            throw new InvalidArgumentException('Akun member ini tidak memiliki alamat email untuk diverifikasi.');
        }

        if ($member->hasVerifiedEmail()) {
            throw new InvalidArgumentException('Alamat email akun member Anda sudah terverifikasi.');
        }

        if (! $member->is_active) {
            throw new InvalidArgumentException('Akun member Anda sedang dinonaktifkan.');
        }

        $limitMessage = EmailVerificationLimiter::failureMessage($email);

        if ($limitMessage !== null) {
            throw new InvalidArgumentException($limitMessage);
        }

        $member->sendEmailVerificationNotification();
        EmailVerificationLimiter::recordSend($email);

        activity('member_auth')
            ->event('verification_sent')
            ->performedOn($member)
            ->causedBy($member)
            ->withProperties([
                'email' => $email,
                'daily_count' => EmailVerificationLimiter::dailyCount($email),
            ])
            ->log('Resent email verification link to member.');
    }

    /**
     * {@inheritDoc}
     */
    public function verifyEmail(int $memberId, string $hash): array
    {
        /** @var Member|null $member */
        $member = Member::query()->find($memberId);

        if ($member === null || $member->email === null || trim($member->email) === '') {
            throw new InvalidArgumentException('Tautan verifikasi email tidak valid.');
        }

        if (! $member->is_active) {
            throw new InvalidArgumentException('Akun member ini sedang dinonaktifkan.');
        }

        if (! hash_equals(sha1($member->getEmailForVerification()), strtolower($hash))) {
            throw new InvalidArgumentException('Tautan verifikasi email tidak valid atau sudah tidak sesuai.');
        }

        if ($member->hasVerifiedEmail()) {
            return [
                'member' => $member,
                'already_verified' => true,
            ];
        }

        $member->markEmailAsVerified();
        event(new Verified($member));

        activity('member_auth')
            ->event('email_verified')
            ->performedOn($member)
            ->causedBy($member)
            ->withProperties([
                'email' => $member->email,
            ])
            ->log('Verified member email address.');

        return [
            'member' => $member,
            'already_verified' => false,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function login(array $credentials, bool $remember = false): Member
    {
        $email = Str::lower(trim($credentials['email']));
        $password = (string) $credentials['password'];
        $guard = Auth::guard('member');

        /** @var Member|null $member */
        $member = Member::query()->where('email', $email)->first();

        if ($member === null || $member->password === null || ! Hash::check($password, $member->password)) {
            event(new Failed('member', $member, ['email' => $email]));

            throw ValidationException::withMessages([
                'email' => 'Email atau password member tidak sesuai.',
            ]);
        }

        if (! $member->is_active) {
            event(new Failed('member', $member, ['email' => $email]));

            throw ValidationException::withMessages([
                'email' => 'Akun member Anda sedang dinonaktifkan. Silakan hubungi tim kami.',
            ]);
        }

        $guard->login($member, $remember);

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        return $member;
    }

    /**
     * {@inheritDoc}
     */
    public function loginOrRegisterFromSocial(SocialProvider $provider, SocialiteUser $socialUser): Member
    {
        $providerUserId = trim((string) $socialUser->getId());

        if ($providerUserId === '') {
            throw new InvalidArgumentException("Profil akun {$provider->label()} tidak memiliki ID pengguna yang valid.");
        }

        $rawEmail = $socialUser->getEmail();
        $email = is_string($rawEmail) && trim($rawEmail) !== ''
            ? Str::lower(trim($rawEmail))
            : null;
        $isEmailVerified = $email !== null && $this->isSocialEmailVerified($provider, $socialUser);
        $rawName = $socialUser->getName() ?: $socialUser->getNickname() ?: $email;
        $name = is_string($rawName) && trim($rawName) !== ''
            ? Str::limit(trim($rawName), 255, '')
            : 'Member '.$provider->label();
        $avatar = $this->sanitizeAvatarUrl($socialUser->getAvatar());

        /** @var Member|null $authenticatedMember */
        $authenticatedMember = Auth::guard('member')->user();

        if ($authenticatedMember instanceof Member) {
            return $this->linkSocialAccountToAuthenticatedMember(
                authenticatedMember: $authenticatedMember,
                provider: $provider,
                providerUserId: $providerUserId,
                email: $email,
                avatar: $avatar,
            );
        }

        $member = DB::transaction(static function () use ($provider, $providerUserId, $email, $isEmailVerified, $name, $avatar): Member {
            $socialAccount = MemberSocialAccount::query()
                ->with('member')
                ->where('provider', $provider->value)
                ->where('provider_user_id', $providerUserId)
                ->first();

            if ($socialAccount !== null && $socialAccount->member !== null) {
                $existingMember = $socialAccount->member;

                if (! $existingMember->is_active) {
                    throw new InvalidArgumentException('Akun member Anda sedang dinonaktifkan. Silakan hubungi tim kami.');
                }

                $socialAccount->forceFill([
                    'provider_email' => $email ?? $socialAccount->provider_email,
                    'avatar_url' => $avatar ?? $socialAccount->avatar_url,
                ])->save();

                if ($avatar !== null && $existingMember->avatar_url === null) {
                    $existingMember->forceFill(['avatar_url' => $avatar])->save();
                }

                return $existingMember;
            }

            $existingMember = $email !== null
                ? Member::query()->where('email', $email)->first()
                : null;

            if ($existingMember !== null) {
                if (! $existingMember->is_active) {
                    throw new InvalidArgumentException('Akun member Anda sedang dinonaktifkan. Silakan hubungi tim kami.');
                }

                // Auto-link by email only when BOTH the provider email and the existing member email are verified.
                if (! $isEmailVerified) {
                    throw new InvalidArgumentException(
                        "Email ini sudah terdaftar. Demi keamanan, silakan masuk terlebih dahulu lalu hubungkan {$provider->label()} melalui halaman Akun Member.",
                    );
                }

                if (! $existingMember->hasVerifiedEmail()) {
                    throw new InvalidArgumentException(
                        'Email ini sudah terdaftar namun belum diverifikasi. Silakan verifikasi email Anda terlebih dahulu sebelum masuk menggunakan akun sosial.',
                    );
                }

                $isNewLink = true;
                $targetMember = $existingMember;

                if ($targetMember->avatar_url === null && $avatar !== null) {
                    $targetMember->forceFill(['avatar_url' => $avatar])->save();
                }
            } else {
                $isNewLink = false;
                $targetMember = Member::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'email_verified_at' => $isEmailVerified ? now() : null,
                    'password' => null,
                    'avatar_url' => $avatar,
                    'sso_provider' => $provider->value,
                    'is_active' => true,
                ]);

                if ($email !== null && ! $isEmailVerified) {
                    $targetMember->sendEmailVerificationNotification();
                    EmailVerificationLimiter::recordSend($email);

                    activity('member_auth')
                        ->event('verification_sent')
                        ->performedOn($targetMember)
                        ->causedBy($targetMember)
                        ->withProperties([
                            'email' => $email,
                            'daily_count' => EmailVerificationLimiter::dailyCount($email),
                            'provider' => $provider->value,
                        ])
                        ->log('Sent email verification link to member.');
                }
            }

            MemberSocialAccount::query()->updateOrCreate(
                [
                    'member_id' => $targetMember->id,
                    'provider' => $provider->value,
                ],
                [
                    'provider_user_id' => $providerUserId,
                    'provider_email' => $email,
                    'avatar_url' => $avatar,
                ],
            );

            activity('member_auth')
                ->event($isNewLink ? 'social_linked' : 'social_registered')
                ->performedOn($targetMember)
                ->causedBy($targetMember)
                ->withProperties([
                    'provider' => $provider->value,
                    'email' => $targetMember->email,
                    'email_verified' => $isEmailVerified,
                ])
                ->log($isNewLink
                    ? "Linked {$provider->value} account to member."
                    : "Registered member via {$provider->value}.");

            return $targetMember;
        });

        Auth::guard('member')->login($member, true);

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        return $member;
    }

    /**
     * Explicitly link a social OAuth account to the currently authenticated member without switching accounts.
     */
    private function linkSocialAccountToAuthenticatedMember(
        Member $authenticatedMember,
        SocialProvider $provider,
        string $providerUserId,
        ?string $email,
        ?string $avatar,
    ): Member {
        if (! $authenticatedMember->is_active) {
            throw new InvalidArgumentException('Akun member Anda sedang dinonaktifkan. Silakan hubungi tim kami.');
        }

        return DB::transaction(static function () use ($authenticatedMember, $provider, $providerUserId, $email, $avatar): Member {
            $existingLink = MemberSocialAccount::query()
                ->where('provider', $provider->value)
                ->where('provider_user_id', $providerUserId)
                ->first();

            if ($existingLink !== null && $existingLink->member_id !== $authenticatedMember->id) {
                throw new InvalidArgumentException(
                    "Akun {$provider->label()} ini sudah terhubung dengan akun member lain.",
                );
            }

            MemberSocialAccount::query()->updateOrCreate(
                [
                    'member_id' => $authenticatedMember->id,
                    'provider' => $provider->value,
                ],
                [
                    'provider_user_id' => $providerUserId,
                    'provider_email' => $email,
                    'avatar_url' => $avatar,
                ],
            );

            if ($authenticatedMember->avatar_url === null && $avatar !== null) {
                $authenticatedMember->forceFill(['avatar_url' => $avatar])->save();
            }

            activity('member_auth')
                ->event('social_linked')
                ->performedOn($authenticatedMember)
                ->causedBy($authenticatedMember)
                ->withProperties([
                    'provider' => $provider->value,
                    'email' => $authenticatedMember->email,
                ])
                ->log("Linked {$provider->value} account to member.");

            return $authenticatedMember;
        });
    }

    /**
     * Determine whether the OAuth provider guarantees that the returned email address is verified.
     */
    private function isSocialEmailVerified(SocialProvider $provider, SocialiteUser $socialUser): bool
    {
        return match ($provider) {
            // Socialite's GithubProvider strictly returns only the primary & verified email.
            SocialProvider::GitHub => true,
            // Google includes an explicit email_verified claim in the raw OIDC/user payload.
            SocialProvider::Google => $this->hasVerifiedEmailClaim($socialUser, ['email_verified', 'verified_email']),
            // Discord's /users/@me payload includes a boolean verified field for the email address.
            SocialProvider::Discord => $this->hasVerifiedEmailClaim($socialUser, ['verified']),
            // LinkedIn OpenID Connect /v2/userinfo includes an explicit email_verified boolean claim.
            SocialProvider::LinkedIn => $this->hasVerifiedEmailClaim($socialUser, ['email_verified']),
            // Facebook standard Graph API does not guarantee email verification; Instagram returns no email.
            SocialProvider::Facebook, SocialProvider::Instagram => false,
        };
    }

    /**
     * Check a provider's raw user payload strictly for a boolean true email verification claim.
     *
     * @param  list<string>  $claimKeys
     */
    private function hasVerifiedEmailClaim(SocialiteUser $socialUser, array $claimKeys): bool
    {
        if (! method_exists($socialUser, 'getRaw')) {
            return false;
        }

        $raw = $socialUser->getRaw();

        if (! is_array($raw)) {
            return false;
        }

        foreach ($claimKeys as $key) {
            if (($raw[$key] ?? false) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function logout(): void
    {
        Auth::guard('member')->logout();

        if (request()->hasSession()) {
            // Only fully invalidate session when no admin web guard session shares the same browser session.
            if (! Auth::guard('web')->check()) {
                request()->session()->invalidate();
            }

            request()->session()->regenerateToken();
        }
    }

    /**
     * {@inheritDoc}
     */
    public function revokeCurrentApiToken(Member $member): void
    {
        $token = $member->token();

        if ($token instanceof Token) {
            RefreshToken::query()
                ->where('access_token_id', $token->getKey())
                ->update(['revoked' => true]);

            $token->revoke();

            activity('member_auth')
                ->event('api_logout')
                ->performedOn($member)
                ->causedBy($member)
                ->withProperties([
                    'email' => $member->email,
                ])
                ->log('Member revoked API access token.');
        }
    }

    /**
     * {@inheritDoc}
     */
    public function formatProfilePayload(Member $member): array
    {
        $providers = $member->relationLoaded('socialAccounts')
            ? $member->socialAccounts->pluck('provider')->values()->all()
            : $member->socialAccounts()->pluck('provider')->values()->all();

        return [
            'sub' => $member->sso_subject ?: (string) $member->getKey(),
            'sso_provider' => $member->sso_provider,
            'sso_subject' => $member->sso_subject,
            'name' => $member->name,
            'email' => $member->email,
            'email_verified' => $member->email_verified_at !== null,
            'avatar_url' => $member->avatar_url,
            'providers' => $providers,
            'created_at' => $member->created_at?->toIso8601String(),
        ];
    }

    /**
     * Allow only safe HTTP(S) avatar URLs from OAuth providers.
     */
    private function sanitizeAvatarUrl(?string $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $trimmed = trim($url);
        $scheme = Str::lower((string) parse_url($trimmed, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true) || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return Str::limit($trimmed, 2048, '');
    }
}
