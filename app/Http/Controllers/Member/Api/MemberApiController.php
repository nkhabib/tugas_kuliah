<?php

namespace App\Http\Controllers\Member\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Member\Api\LogoutRequest;
use App\Http\Requests\Member\Api\MeRequest;
use App\Http\Requests\Member\Api\RegisterMemberRequest;
use App\Models\Member;
use App\Services\MemberAuth\MemberAuthContract;
use App\Support\ErrorLogger;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

class MemberApiController extends Controller
{
    public function __construct(
        protected MemberAuthContract $memberAuthService,
    ) {}

    /**
     * Register a new member account via API. Clients obtain tokens via Passport Authorization Code + PKCE.
     */
    public function register(RegisterMemberRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return ErrorLogger::run(
            callback: function () use ($validated): JsonResponse {
                $member = $this->memberAuthService->register($validated);

                return response()->json([
                    'message' => 'Registrasi member berhasil. Silakan login melalui alur OAuth untuk memperoleh token.',
                    'data' => $this->memberAuthService->formatProfilePayload($member),
                ], 201);
            },
            onDomainError: static fn (InvalidArgumentException $exception): JsonResponse => response()->json([
                'message' => $exception->getMessage(),
            ], 422),
            onError: static fn (): JsonResponse => response()->json([
                'message' => 'Terjadi kesalahan saat memproses registrasi member.',
            ], 500),
            function: __METHOD__,
        );
    }

    /**
     * Return the authenticated member profile in a stable, OIDC-compatible JSON shape.
     */
    public function me(MeRequest $request): JsonResponse
    {
        $request->validated();

        return ErrorLogger::run(
            callback: function () use ($request): JsonResponse {
                /** @var Member $member */
                $member = $request->user('member-api');

                return response()->json([
                    'data' => $this->memberAuthService->formatProfilePayload($member),
                ]);
            },
            onError: static fn (): JsonResponse => response()->json([
                'message' => 'Terjadi kesalahan saat memuat profil member.',
            ], 500),
            function: __METHOD__,
        );
    }

    /**
     * Revoke the member's current Passport access token and linked refresh tokens.
     */
    public function logout(LogoutRequest $request): JsonResponse
    {
        $request->validated();

        return ErrorLogger::run(
            callback: function () use ($request): JsonResponse {
                /** @var Member $member */
                $member = $request->user('member-api');
                $this->memberAuthService->revokeCurrentApiToken($member);

                return response()->json([
                    'message' => 'Token akses berhasil dicabut.',
                ]);
            },
            onError: static fn (): JsonResponse => response()->json([
                'message' => 'Terjadi kesalahan saat keluar dari sesi API.',
            ], 500),
            function: __METHOD__,
        );
    }
}
