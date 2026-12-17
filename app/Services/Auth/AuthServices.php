<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AuthServices implements AuthContract
{
    /**
     * {@inheritDoc}
     */
    public function login(array $credentials, bool $remember = false): bool
    {
        $email = Str::lower(trim((string) ($credentials['email'] ?? '')));
        $password = (string) ($credentials['password'] ?? '');

        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! $user->canAccessAdmin()) {
            return false;
        }

        if (! Auth::guard('web')->attempt(['email' => $user->email, 'password' => $password], $remember)) {
            return false;
        }

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function forgotPassword(string $email): bool
    {
        $normalizedEmail = Str::lower(trim($email));
        $user = User::query()->where('email', $normalizedEmail)->first();

        if ($user === null || ! $user->canAccessAdmin()) {
            return false;
        }

        $status = Password::sendResetLink(['email' => $user->email]);

        return $status === Password::RESET_LINK_SENT;
    }

    /**
     * {@inheritDoc}
     */
    public function resetPassword(array $data): bool
    {
        $payload = [
            'token' => (string) ($data['token'] ?? ''),
            'email' => Str::lower(trim((string) ($data['email'] ?? ''))),
            'password' => (string) ($data['password'] ?? ''),
            'password_confirmation' => (string) ($data['password_confirmation'] ?? ''),
        ];

        $status = Password::reset(
            $payload,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                ])->setRememberToken(Str::random(60));

                $user->save();

                event(new PasswordReset($user));
            },
        );

        return $status === Password::PASSWORD_RESET;
    }

    /**
     * {@inheritDoc}
     */
    public function logout(): bool
    {
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();

            if (request()->hasSession()) {
                request()->session()->invalidate();
                request()->session()->regenerateToken();
            }
        }

        return true;
    }
}
