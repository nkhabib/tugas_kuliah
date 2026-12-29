<?php

namespace App\Listeners;

use App\Models\Member;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;

class LogAuthActivity
{
    /**
     * Handle successful authentication events.
     */
    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof Member) {
            activity('member_auth')
                ->event('login')
                ->performedOn($event->user)
                ->causedBy($event->user)
                ->withProperties([
                    'guard' => $event->guard,
                    'email' => $event->user->email,
                    'remember' => $event->remember,
                ])
                ->log('Member logged in.');

            return;
        }

        if (! $event->user instanceof User) {
            return;
        }

        activity('auth')
            ->event('login')
            ->performedOn($event->user)
            ->causedBy($event->user)
            ->withProperties([
                'guard' => $event->guard,
                'email' => $event->user->email,
                'remember' => $event->remember,
            ])
            ->log('Logged in to the admin panel.');
    }

    /**
     * Handle failed authentication attempts without recording passwords.
     */
    public function handleFailed(Failed $event): void
    {
        if ($event->guard === 'member' || $event->user instanceof Member) {
            $member = $event->user instanceof Member ? $event->user : null;
            $email = Str::lower(trim((string) ($event->credentials['email'] ?? $member?->email ?? '')));

            $reason = match (true) {
                $member === null => 'account_not_found',
                ! $member->is_active => 'account_inactive',
                default => 'invalid_credentials',
            };

            $logger = activity('member_auth')
                ->event('login_failed')
                ->withProperties([
                    'guard' => $event->guard,
                    'email' => $email,
                    'reason' => $reason,
                ]);

            if ($member !== null) {
                $logger->performedOn($member)->causedBy($member);
            } else {
                $logger->causedByAnonymous();
            }

            $logger->log("Failed member login attempt for email ':properties.email'.");

            return;
        }

        $user = $event->user instanceof User ? $event->user : null;
        $email = Str::lower(trim((string) ($event->credentials['email'] ?? $user?->email ?? '')));

        $reason = match (true) {
            $user === null => 'account_not_found',
            ! $user->canAccessAdmin() => 'no_admin_access',
            default => 'invalid_credentials',
        };

        $logger = activity('auth')
            ->event('login_failed')
            ->withProperties([
                'guard' => $event->guard,
                'email' => $email,
                'reason' => $reason,
            ]);

        if ($user !== null) {
            $logger->performedOn($user)->causedBy($user);
        } else {
            $logger->causedByAnonymous();
        }

        $logger->log("Failed login attempt for email ':properties.email'.");
    }

    /**
     * Handle logout events.
     */
    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof Member) {
            activity('member_auth')
                ->event('logout')
                ->performedOn($event->user)
                ->causedBy($event->user)
                ->withProperties([
                    'guard' => $event->guard,
                    'email' => $event->user->email,
                ])
                ->log('Member logged out.');

            return;
        }

        if (! $event->user instanceof User) {
            return;
        }

        activity('auth')
            ->event('logout')
            ->performedOn($event->user)
            ->causedBy($event->user)
            ->withProperties([
                'guard' => $event->guard,
                'email' => $event->user->email,
            ])
            ->log('Logged out from the admin panel.');
    }

    /**
     * Handle password reset link sent events.
     */
    public function handlePasswordResetLinkSent(PasswordResetLinkSent $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        activity('auth')
            ->event('password_reset_requested')
            ->performedOn($event->user)
            ->causedBy($event->user)
            ->withProperties([
                'email' => $event->user->email,
            ])
            ->log('Requested a password reset link.');
    }

    /**
     * Handle completed password reset events.
     */
    public function handlePasswordReset(PasswordReset $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        activity('auth')
            ->event('password_reset')
            ->performedOn($event->user)
            ->causedBy($event->user)
            ->withProperties([
                'email' => $event->user->email,
            ])
            ->log('Password was reset via reset link.');
    }

    /**
     * Register the auth event listeners for the subscriber.
     *
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'handleLogin',
            Failed::class => 'handleFailed',
            Logout::class => 'handleLogout',
            PasswordResetLinkSent::class => 'handlePasswordResetLinkSent',
            PasswordReset::class => 'handlePasswordReset',
        ];
    }
}
