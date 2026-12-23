<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\HandlesActionErrors;
use App\Services\Auth\AuthContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dashboard Admin')]
class Dashboard extends Component
{
    use HandlesActionErrors;

    private AuthContract $authService;

    /**
     * Inject the authentication contract on every Livewire request.
     */
    public function boot(AuthContract $authService): void
    {
        $this->authService = $authService;
    }

    /**
     * Log out the authenticated admin user.
     */
    public function logout(): void
    {
        $this->executeSafely(
            function (): void {
                $this->authService->logout();
                $this->redirectRoute('admin.login', navigate: false);
            },
            fallbackMessage: 'Terjadi kesalahan sistem saat keluar dari sesi. Silakan coba lagi.',
            source: __METHOD__,
        );
    }

    public function render(): View
    {
        return view('livewire.admin.dashboard', [
            'user' => Auth::user(),
        ]);
    }
}
