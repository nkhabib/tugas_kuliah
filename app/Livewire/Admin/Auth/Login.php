<?php

namespace App\Livewire\Admin\Auth;

use App\Livewire\Concerns\HandlesActionErrors;
use App\Rules\PasswordResetLimit;
use App\Services\Auth\AuthContract;
use App\Services\Recaptcha\RecaptchaContract;
use App\Support\PasswordResetLimiter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.auth')]
#[Title('Login Admin')]
class Login extends Component
{
    use HandlesActionErrors;

    public string $mode = 'login';

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public string $recaptchaToken = '';

    public string $statusMessage = '';

    public string $errorMessage = '';

    public int $resendAvailableAt = 0;

    private AuthContract $authService;

    private RecaptchaContract $recaptchaService;

    /**
     * Inject the authentication and reCAPTCHA contracts on every Livewire request.
     */
    public function boot(AuthContract $authService, RecaptchaContract $recaptchaService): void
    {
        $this->authService = $authService;
        $this->recaptchaService = $recaptchaService;
    }

    /**
     * Initialize component state from route or flash status.
     */
    public function mount(?string $initialMode = null): void
    {
        if ($initialMode === 'forgot' || request()->routeIs('admin.password.request') || request()->query('mode') === 'forgot') {
            $this->mode = 'forgot';
        }

        if (session()->has('status')) {
            $this->statusMessage = (string) session('status');
        }

        if (session()->has('error')) {
            $this->errorMessage = (string) session('error');
        }
    }

    /**
     * Switch between login and forgot-password views.
     */
    public function switchMode(string $mode): void
    {
        if (! in_array($mode, ['login', 'forgot', 'forgot_sent'], true)) {
            return;
        }

        $this->resetValidation();
        $this->password = '';
        $this->recaptchaToken = '';
        $this->statusMessage = '';
        $this->errorMessage = '';
        $this->mode = $mode;
    }

    /**
     * Attempt to authenticate the admin/editorial user.
     */
    public function authenticate(?string $recaptchaToken = null): void
    {
        $validated = $this->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Password wajib diisi.',
        ]);

        $throttleKey = $this->throttleKey('admin-login', $validated['email']);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->addError('email', "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.");

            return;
        }

        if (! $this->verifyRecaptcha($recaptchaToken)) {
            return;
        }

        $this->executeSafely(
            function () use ($validated, $throttleKey): void {
                $authenticated = $this->authService->login(
                    credentials: [
                        'email' => $validated['email'],
                        'password' => $validated['password'],
                    ],
                    remember: (bool) $validated['remember'],
                );

                if (! $authenticated) {
                    RateLimiter::hit($throttleKey, 60);
                    $this->dispatch('recaptcha-reset');
                    $this->addError('email', 'Email atau password tidak valid, atau akun Anda tidak memiliki akses admin.');

                    return;
                }

                RateLimiter::clear($throttleKey);

                $this->redirectRoute('admin.dashboard', navigate: false);
            },
            fallbackMessage: 'Terjadi kesalahan sistem saat login. Silakan coba lagi.',
            onError: function (string $message): void {
                $this->dispatch('recaptcha-reset');
                $this->errorMessage = $message;
            },
            source: __METHOD__,
        );
    }

    /**
     * Send a password reset link to the provided admin email.
     */
    public function sendResetLink(?string $recaptchaToken = null): void
    {
        $this->dispatchResetLink($recaptchaToken);
    }

    /**
     * Resend the password reset email after the 1-minute cooldown expires.
     */
    public function resendResetLink(?string $recaptchaToken = null): void
    {
        $this->dispatchResetLink($recaptchaToken, isResend: true);
    }

    public function render(): View
    {
        $dailySendCount = $this->email !== '' ? PasswordResetLimiter::dailyCount($this->email) : 0;

        return view('livewire.admin.auth.login', [
            'recaptchaEnabled' => $this->recaptchaService->isEnabled(),
            'recaptchaSiteKey' => $this->recaptchaService->siteKey(),
            'expiresInMinutes' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 15),
            'dailySendCount' => $dailySendCount,
            'dailySendLimit' => PasswordResetLimiter::DAILY_LIMIT,
            'dailyLimitReached' => $dailySendCount >= PasswordResetLimiter::DAILY_LIMIT,
        ]);
    }

    private function dispatchResetLink(?string $recaptchaToken, bool $isResend = false): void
    {
        $this->email = Str::lower(trim($this->email));
        $this->statusMessage = '';
        $this->errorMessage = '';

        $validated = $this->validate([
            'email' => ['required', 'string', 'email', Rule::exists('users', 'email'), new PasswordResetLimit],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.exists' => 'Email tidak terdaftar pada sistem.',
        ]);

        if (! $this->verifyRecaptcha($recaptchaToken)) {
            return;
        }

        $this->executeSafely(
            function () use ($validated, $isResend): void {
                $sent = $this->authService->forgotPassword($validated['email']);
                $this->dispatch('recaptcha-reset');

                if (! $sent) {
                    $this->addError('email', 'Tautan reset password gagal dikirim atau akun tidak memiliki akses admin. Silakan coba lagi.');

                    return;
                }

                $this->resendAvailableAt = PasswordResetLimiter::cooldownUntil($validated['email']);
                $this->mode = 'forgot_sent';
                $this->statusMessage = $isResend
                    ? "Tautan reset password baru telah dikirim ulang ke {$validated['email']}."
                    : "Tautan reset password telah dikirim ke {$validated['email']}.";
            },
            fallbackMessage: 'Terjadi kesalahan sistem saat mengirim tautan reset password. Silakan coba lagi.',
            onError: function (string $message): void {
                $this->dispatch('recaptcha-reset');
                $this->errorMessage = $message;
            },
            source: __METHOD__,
        );
    }

    private function verifyRecaptcha(?string $token): bool
    {
        $resolvedToken = $token ?? $this->recaptchaToken;
        $this->recaptchaToken = '';

        if ($this->recaptchaService->verify($resolvedToken, request()->ip())) {
            return true;
        }

        $this->dispatch('recaptcha-reset');
        $this->addError('recaptchaToken', 'Silakan centang verifikasi reCAPTCHA terlebih dahulu.');

        return false;
    }

    private function throttleKey(string $prefix, string $email): string
    {
        return $prefix.'|'.Str::transliterate(Str::lower(trim($email))).'|'.request()->ip();
    }
}
