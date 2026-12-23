<?php

namespace App\Livewire\Admin\Auth;

use App\Livewire\Concerns\HandlesActionErrors;
use App\Services\Auth\AuthContract;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.auth')]
#[Title('Reset Password Admin')]
class ResetPassword extends Component
{
    use HandlesActionErrors;

    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    private AuthContract $authService;

    /**
     * Inject the authentication contract on every Livewire request.
     */
    public function boot(AuthContract $authService): void
    {
        $this->authService = $authService;
    }

    /**
     * Initialize token and email from route and query string.
     */
    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    /**
     * Reset the admin user's password.
     */
    public function resetPassword(): void
    {
        $validated = $this->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Password baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $this->executeSafely(
            function () use ($validated): void {
                $reset = $this->authService->resetPassword($validated);

                if (! $reset) {
                    $this->addError('email', 'Token reset password tidak valid atau sudah kedaluwarsa.');

                    return;
                }

                session()->flash('status', 'Password berhasil diperbarui. Silakan masuk dengan password baru Anda.');

                $this->redirectRoute('admin.login', navigate: false);
            },
            fallbackMessage: 'Terjadi kesalahan sistem saat mereset password. Silakan coba lagi.',
            onError: fn (string $message) => $this->addError('email', $message),
            source: __METHOD__,
        );
    }

    public function render(): View
    {
        return view('livewire.admin.auth.reset-password');
    }
}
