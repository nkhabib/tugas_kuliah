<?php

namespace App\Livewire\Admin\Auth;

use App\Services\Auth\AuthContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.auth')]
#[Title('Login Admin')]
class Login extends Component
{
    public string $mode = 'login';

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public string $statusMessage = '';

    private AuthContract $authService;

    /**
     * Inject the authentication contract on every Livewire request.
     */
    public function boot(AuthContract $authService): void
    {
        $this->authService = $authService;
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
    }

    /**
     * Switch between login and forgot-password views.
     */
    public function switchMode(string $mode): void
    {
        if (! in_array($mode, ['login', 'forgot'], true)) {
            return;
        }

        $this->resetValidation();
        $this->password = '';
        $this->statusMessage = '';
        $this->mode = $mode;
    }

    /**
     * Attempt to authenticate the admin/editorial user.
     */
    public function authenticate(): void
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

        $authenticated = $this->authService->login(
            credentials: [
                'email' => $validated['email'],
                'password' => $validated['password'],
            ],
            remember: (bool) $validated['remember'],
        );

        if (! $authenticated) {
            RateLimiter::hit($throttleKey, 60);
            $this->addError('email', 'Email atau password tidak valid, atau akun Anda tidak memiliki akses admin.');

            return;
        }

        RateLimiter::clear($throttleKey);

        $this->redirectRoute('admin.dashboard', navigate: false);
    }

    /**
     * Send a password reset link to the provided admin email.
     */
    public function sendResetLink(): void
    {
        $validated = $this->validate([
            'email' => ['required', 'string', 'email'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $throttleKey = $this->throttleKey('admin-forgot', $validated['email']);

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->addError('email', "Terlalu banyak permintaan reset password. Silakan tunggu {$seconds} detik.");

            return;
        }

        RateLimiter::hit($throttleKey, 60);

        $this->authService->forgotPassword($validated['email']);

        $this->statusMessage = 'Jika email terdaftar sebagai akun Super Admin, Admin, atau Creator, tautan reset password telah dikirim ke email Anda.';
    }

    public function render(): View
    {
        return view('livewire.admin.auth.login');
    }

    private function throttleKey(string $prefix, string $email): string
    {
        return $prefix.'|'.Str::transliterate(Str::lower(trim($email))).'|'.request()->ip();
    }
}
