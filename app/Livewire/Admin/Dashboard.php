<?php

namespace App\Livewire\Admin;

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
        $this->authService->logout();

        $this->redirectRoute('admin.login', navigate: false);
    }

    public function render(): View
    {
        return view('livewire.admin.dashboard', [
            'user' => Auth::user(),
        ]);
    }
}
