<?php

use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\EnsureMemberEmailVerified;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ErrorLogger;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: [
            '127.0.0.1',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'admin.role' => EnsureAdminRole::class,
            'member.verified' => EnsureMemberEmailVerified::class,
            'security.headers' => SecurityHeaders::class,
        ]);

        $middleware->redirectGuestsTo(
            fn (Request $request): ?string => match (true) {
                $request->is('api/*') || $request->expectsJson() => null,
                $request->is('member', 'member/*', 'oauth/*') => route('member.login'),
                default => route('admin.login'),
            },
        );

        $middleware->redirectUsersTo(
            fn (Request $request): string => $request->is('member', 'member/*')
                ? route('member.dashboard')
                : route('admin.dashboard'),
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Attach safe, non-sensitive request context once globally for every reported exception.
        $exceptions->context(static fn (): array => ErrorLogger::requestContext());

        $exceptions->render(function (InvalidSignatureException $exception, Request $request) {
            if ($request->routeIs('admin.password.reset')) {
                return redirect()
                    ->route('admin.password.request')
                    ->with('error', 'Tautan reset password tidak valid atau telah kedaluwarsa (berlaku 15 menit). Silakan minta tautan baru.');
            }

            if ($request->routeIs('member.verification.verify')) {
                $targetRoute = $request->user('member') !== null
                    ? 'member.verification.notice'
                    : 'member.login';

                return redirect()
                    ->route($targetRoute)
                    ->with('error', 'Tautan verifikasi email tidak valid atau telah kedaluwarsa. Silakan kirim ulang email verifikasi.');
            }

            return null;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
