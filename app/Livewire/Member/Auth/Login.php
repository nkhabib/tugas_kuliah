<?php

namespace App\Livewire\Member\Auth;

use App\Livewire\Concerns\HandlesActionErrors;
use App\Services\MemberAuth\MemberAuthContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.auth')]
#[Title('Masuk Member')]
class Login extends Component
{
    use HandlesActionErrors;

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    private MemberAuthContract $memberAuthService;

    public function boot(MemberAuthContract $memberAuthService): void
    {
        $this->memberAuthService = $memberAuthService;
    }

    /**
     * Authenticate the member and redirect to the intended page or member dashboard.
     */
    public function authenticate(): void
    {
        $validated = $this->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Password wajib diisi.',
        ]);

        $throttleKey = 'member-login:'.Str::transliterate(Str::lower($validated['email'])).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan masuk. Silakan coba lagi dalam {$seconds} detik.",
            ]);
        }

        $this->executeSafely(
            callback: function () use ($validated, $throttleKey): void {
                try {
                    $member = $this->memberAuthService->login(
                        credentials: [
                            'email' => $validated['email'],
                            'password' => $validated['password'],
                        ],
                        remember: $this->remember,
                    );
                } catch (ValidationException $exception) {
                    RateLimiter::hit($throttleKey, 60);

                    throw $exception;
                }

                RateLimiter::clear($throttleKey);

                if ($member->email !== null && ! $member->hasVerifiedEmail()) {
                    $this->redirect(route('member.verification.notice'), navigate: false);

                    return;
                }

                $this->redirectIntended(default: route('member.dashboard'), navigate: false);
            },
            onError: function (): void {
                $this->addError('email', 'Terjadi kesalahan sistem saat memproses login. Silakan coba lagi.');
            },
            source: __METHOD__,
        );
    }

    public function render(): View
    {
        return view('livewire.member.auth.login');
    }
}
