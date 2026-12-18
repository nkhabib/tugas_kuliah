<?php

namespace App\Services\Auth;

use Illuminate\Container\Attributes\Bind;

#[Bind(AuthServices::class)]
interface AuthContract
{
    /**
     * Authenticate an admin/editorial user into the web session.
     *
     * @param  array{email: string, password: string}  $credentials
     */
    public function login(array $credentials, bool $remember = false): bool;

    /**
     * Send a password reset link to the given email address.
     */
    public function forgotPassword(string $email): bool;

    /**
     * Reset a user's password using a valid reset token.
     *
     * @param  array{token: string, email: string, password: string, password_confirmation: string}  $data
     */
    public function resetPassword(array $data): bool;

    /**
     * Log out the current user from the web session.
     */
    public function logout(): bool;
}
