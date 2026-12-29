<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Member\LogoutRequest;
use App\Services\MemberAuth\MemberAuthContract;
use App\Support\ErrorLogger;
use Illuminate\Http\RedirectResponse;

class MemberAuthController extends Controller
{
    public function __construct(
        protected MemberAuthContract $memberAuthService,
    ) {}

    /**
     * Log out the authenticated member and redirect to the member login page.
     */
    public function logout(LogoutRequest $request): RedirectResponse
    {
        $request->validated();

        return ErrorLogger::run(
            callback: function (): RedirectResponse {
                $this->memberAuthService->logout();

                return redirect()
                    ->route('member.login')
                    ->with('status', 'Anda telah keluar dari akun member.');
            },
            onError: static fn (): RedirectResponse => redirect()
                ->route('member.login')
                ->with('error', 'Terjadi kendala saat keluar dari sesi. Silakan coba kembali.'),
            function: __METHOD__,
        );
    }
}
