<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\HandlesActionErrors;
use App\Services\Profile\ProfileContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Profil Saya')]
class Profile extends Component
{
    use HandlesActionErrors;

    public string $name = '';

    public string $email = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $profileStatus = '';

    public string $passwordStatus = '';

    private ProfileContract $profileService;

    /**
     * Inject the profile service contract on every Livewire request.
     */
    public function boot(ProfileContract $profileService): void
    {
        $this->profileService = $profileService;
    }

    /**
     * Populate the profile form from the authenticated user.
     */
    public function mount(): void
    {
        $user = Auth::user();

        $this->name = (string) ($user?->name ?? '');
        $this->email = (string) ($user?->email ?? '');
    }

    /**
     * Update the authenticated user's profile details.
     */
    public function updateProfile(): void
    {
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        $this->profileStatus = '';

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email tersebut sudah digunakan akun lain.',
        ]);

        $this->executeSafely(
            function () use ($user, $validated): void {
                $updatedUser = $this->profileService->updateProfile($user, $validated);

                $this->name = $updatedUser->name;
                $this->email = $updatedUser->email;
                $this->profileStatus = 'Profil berhasil diperbarui.';
            },
            fallbackMessage: 'Terjadi kesalahan sistem saat memperbarui profil. Silakan coba lagi.',
            onError: fn (string $message) => $this->addError('name', $message),
            source: __METHOD__,
        );
    }

    /**
     * Update the authenticated user's password.
     */
    public function updatePassword(): void
    {
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        $this->passwordStatus = '';

        $validated = $this->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'current_password.current_password' => 'Password saat ini tidak sesuai.',
            'password.required' => 'Password baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        $this->executeSafely(
            function () use ($user, $validated): void {
                $this->profileService->updatePassword($user, $validated['password']);

                $this->reset(['current_password', 'password', 'password_confirmation']);
                $this->passwordStatus = 'Password berhasil diperbarui.';
            },
            fallbackMessage: 'Terjadi kesalahan sistem saat memperbarui password. Silakan coba lagi.',
            onError: fn (string $message) => $this->addError('password', $message),
            source: __METHOD__,
        );
    }

    public function render(): View
    {
        return view('livewire.admin.profile', [
            'user' => Auth::user(),
        ]);
    }
}
