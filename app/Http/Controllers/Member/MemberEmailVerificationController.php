<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Member\VerifyMemberEmailRequest;
use App\Services\MemberAuth\MemberAuthContract;
use App\Support\ErrorLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class MemberEmailVerificationController extends Controller
{
    public function __construct(
        protected MemberAuthContract $memberAuthService,
    ) {}

    /**
     * Verify a member's email address from a temporary signed link.
     */
    public function verify(VerifyMemberEmailRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        return ErrorLogger::run(
            callback: function () use ($validated): RedirectResponse {
                $result = $this->memberAuthService->verifyEmail(
                    memberId: (int) $validated['id'],
                    hash: (string) $validated['hash'],
                );

                $member = $result['member'];
                $alreadyVerified = $result['already_verified'];

                $message = $alreadyVerified
                    ? 'Email akun member Anda sudah terverifikasi sebelumnya.'
                    : 'Email akun member Anda berhasil diverifikasi. Selamat datang!';

                $currentMember = Auth::guard('member')->user();

                if ($currentMember !== null && $currentMember->getAuthIdentifier() === $member->getAuthIdentifier()) {
                    return redirect()
                        ->route('member.dashboard')
                        ->with('status', $message);
                }

                return redirect()
                    ->route('member.login')
                    ->with('status', $alreadyVerified
                        ? 'Email akun Anda sudah terverifikasi. Silakan masuk.'
                        : 'Email berhasil diverifikasi! Silakan masuk menggunakan email dan password Anda.');
            },
            onDomainError: static fn (InvalidArgumentException $exception): RedirectResponse => redirect()
                ->route(Auth::guard('member')->check() ? 'member.verification.notice' : 'member.login')
                ->with('error', $exception->getMessage()),
            onError: static fn (): RedirectResponse => redirect()
                ->route(Auth::guard('member')->check() ? 'member.verification.notice' : 'member.login')
                ->with('error', 'Terjadi kendala saat memverifikasi email. Silakan coba kirim ulang tautan verifikasi.'),
            function: __METHOD__,
        );
    }
}
