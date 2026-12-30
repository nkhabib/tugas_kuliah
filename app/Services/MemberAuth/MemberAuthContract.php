<?php

namespace App\Services\MemberAuth;

use App\Enums\SocialProvider;
use App\Models\Member;
use Illuminate\Container\Attributes\Bind;
use Laravel\Socialite\Contracts\User as SocialiteUser;

#[Bind(MemberAuthServices::class)]
interface MemberAuthContract
{
    /**
     * Register a new member account using email and password.
     *
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function register(array $data): Member;

    /**
     * Resend the signed email verification link subject to 1-minute cooldown and 5/day limit.
     */
    public function resendVerificationEmail(Member $member): void;

    /**
     * Verify a member's email address from a signed verification link.
     *
     * @return array{member: Member, already_verified: bool}
     */
    public function verifyEmail(int $memberId, string $hash): array;

    /**
     * Authenticate a member on the session-based "member" guard.
     *
     * @param  array{email: string, password: string}  $credentials
     */
    public function login(array $credentials, bool $remember = false): Member;

    /**
     * Authenticate or provision a member account from a Socialite OAuth profile.
     */
    public function loginOrRegisterFromSocial(SocialProvider $provider, SocialiteUser $socialUser): Member;

    /**
     * Log out the currently authenticated member from the "member" session guard.
     */
    public function logout(): void;

    /**
     * Revoke the member's current Passport access token and its linked refresh tokens.
     */
    public function revokeCurrentApiToken(Member $member): void;

    /**
     * Build a stable, OIDC-compatible profile payload for web and mobile API consumers.
     *
     * @return array{
     *     sub: string,
     *     sso_provider: ?string,
     *     sso_subject: ?string,
     *     name: string,
     *     email: ?string,
     *     email_verified: bool,
     *     avatar_url: ?string,
     *     providers: list<string>,
     *     created_at: ?string,
     * }
     */
    public function formatProfilePayload(Member $member): array;
}
