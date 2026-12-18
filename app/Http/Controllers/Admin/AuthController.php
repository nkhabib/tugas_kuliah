<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\LogoutRequest;
use App\Services\Auth\AuthContract;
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

        $this->authService->logout();

        return redirect()->route('admin.login');
    }
}
