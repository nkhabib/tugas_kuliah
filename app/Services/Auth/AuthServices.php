<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Support\PasswordResetLimiter;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthServices implements AuthContract
{
    /**
     * {@inheritDoc}
     *
     * Login, Failed, Logout, PasswordResetLinkSent, and PasswordReset activities
     * are logged automatically by App\Listeners\LogAuthActivity.
     */
    public function login(array $credentials, bool $remember = false): bool
    {
        $email = Str::lower(trim((string) ($credentials['email'] ?? '')));
        $password = (string) ($credentials['password'] ?? '');

        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! $user->canAccessAdmin()) {
            event(new Failed('web', $user, ['email' => $email]));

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

        $limitMessage = PasswordResetLimiter::failureMessage($user->email);

        if ($limitMessage !== null) {
            throw ValidationException::withMessages([
                'email' => [$limitMessage],
            ]);
        }

        try {
            $status = Password::sendResetLink(['email' => $user->email]);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        if ($status !== Password::RESET_LINK_SENT) {
            return false;
        }

        PasswordResetLimiter::recordSend($user->email);

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function resetPassword(array $data): bool
    {
        $normalizedEmail = Str::lower(trim((string) ($data['email'] ?? '')));
        $targetUser = User::query()->where('email', $normalizedEmail)->first();

        if ($targetUser === null || ! $targetUser->canAccessAdmin()) {
            return false;
        }

        $payload = [
            'token' => (string) ($data['token'] ?? ''),
            'email' => $targetUser->email,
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

                // Revoke all Sanctum API tokens across every device.
                $user->tokens()->delete();

                // Terminate all active web sessions for this user when using database sessions.
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))
                        ->table(config('session.table', 'sessions'))
                        ->where('user_id', $user->getKey())
                        ->delete();
                }

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return false;
        }

        if (Auth::guard('web')->check()) {
            $this->logout();
        }

        return true;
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
