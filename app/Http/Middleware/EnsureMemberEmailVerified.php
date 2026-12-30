<?php

namespace App\Http\Middleware;

use App\Models\Member;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMemberEmailVerified
{
    /**
     * Require email verification for member accounts that have an email address.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user('member-api') ?? $request->user('member');

        if ($member instanceof Member && $member->email !== null && ! $member->hasVerifiedEmail()) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Email akun member Anda belum diverifikasi. Silakan cek kotak masuk email Anda terlebih dahulu.',
                ], 403);
            }

            return redirect()
                ->route('member.verification.notice')
                ->with('error', 'Silakan verifikasi alamat email Anda terlebih dahulu untuk mengakses halaman ini.');
        }

        return $next($request);
    }
}
