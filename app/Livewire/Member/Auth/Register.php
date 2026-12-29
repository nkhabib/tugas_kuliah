<?php

namespace App\Livewire\Member\Auth;

use App\Livewire\Concerns\HandlesActionErrors;
use App\Services\MemberAuth\MemberAuthContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.auth')]
#[Title('Daftar Member')]
class Register extends Component
{
    use HandlesActionErrors;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    private MemberAuthContract $memberAuthService;

    public function boot(MemberAuthContract $memberAuthService): void
    {
        $this->memberAuthService = $memberAuthService;
    }

    /**
     * Register a new member account, sign in on the member guard, and redirect to the dashboard.
     */
    public function register(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:members,email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.min' => 'Nama lengkap minimal 2 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar sebagai member.',
            'password.required' => 'Password wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $throttleKey = 'member-register:'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan pendaftaran. Silakan coba lagi dalam {$seconds} detik.",
            ]);
        }

        RateLimiter::hit($throttleKey, 60);

        $this->executeSafely(
            callback: function () use ($validated): void {
                $member = $this->memberAuthService->register($validated);

                Auth::guard('member')->login($member, true);

                if (request()->hasSession()) {
                    request()->session()->regenerate();
                }

                $this->redirectIntended(default: route('member.dashboard'), navigate: false);
            },
            onError: function (): void {
                $this->addError('email', 'Terjadi kesalahan sistem saat mendaftarkan akun. Silakan coba lagi.');
            },
            source: __METHOD__,
        );
    }

    public function render(): View
    {
        return view('livewire.member.auth.register');
    }
}
