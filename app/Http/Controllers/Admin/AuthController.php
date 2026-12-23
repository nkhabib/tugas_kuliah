<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\LogoutRequest;
use App\Services\Auth\AuthContract;
use App\Support\ErrorLogger;
use Illuminate\Http\RedirectResponse;

class AuthController extends Controller
{
    public function __construct(
        protected AuthContract $authService,
    ) {}

    /**
     * Log out the authenticated admin user and redirect to the login page.
     */
    public function logout(LogoutRequest $request): RedirectResponse
    {
        $request->validated();

        return ErrorLogger::run(
            callback: function (): RedirectResponse {
                $this->authService->logout();

                return redirect()->route('admin.login');
            },
            onError: static fn (): RedirectResponse => redirect()
                ->route('admin.login')
                ->with('error', 'Terjadi kendala saat keluar dari sesi. Silakan coba masuk kembali.'),
            function: __METHOD__,
        );
    }
}
