<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Admin\Auth\Login;
use App\Livewire\Admin\Auth\ResetPassword as ResetPasswordComponent;
use App\Livewire\Admin\Dashboard;
use App\Models\User;
use App\Notifications\AdminResetPasswordNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAuthWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_page_renders_without_register_or_laravel_branding(): void
    {
        $response = $this->get(route('admin.login'));

        $response->assertStatus(200)
            ->assertSee('Masuk Panel Admin')
            ->assertSee('Lupa password?')
            ->assertDontSee('Daftar');

        $this->assertStringNotContainsStringIgnoringCase('laravel', $response->getContent());
        $this->get('/register')->assertNotFound();
    }

    public function test_forgot_password_route_opens_forgot_password_form(): void
    {
        $this->get(route('admin.password.request'))
            ->assertStatus(200)
            ->assertSee('Lupa Password')
            ->assertSee('Kirim Tautan Reset Password');
    }

    #[DataProvider('allowedRolesProvider')]
    public function test_allowed_roles_can_log_in_through_livewire_form(UserRole $role): void
    {
        $user = User::factory()->withRole($role)->create([
            'password' => 'secret123',
        ]);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'secret123')
            ->set('remember', true)
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->remember_token);
    }

    /**
     * @return array<string, array{0: UserRole}>
     */
    public static function allowedRolesProvider(): array
    {
        return [
            'super admin' => [UserRole::SuperAdmin],
            'admin' => [UserRole::Admin],
            'creator' => [UserRole::Creator],
        ];
    }

    public function test_user_without_spatie_role_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'password' => 'secret123',
        ]);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'secret123')
            ->call('authenticate')
            ->assertHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_invalid_credentials_fail_login_and_stay_guest(): void
    {
        $user = User::factory()->admin()->create([
            'password' => 'secret123',
        ]);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'wrong-password')
            ->call('authenticate')
            ->assertHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $user = User::factory()->admin()->create([
            'password' => 'secret123',
        ]);

        for ($i = 0; $i < 5; $i++) {
            Livewire::test(Login::class)
                ->set('email', $user->email)
                ->set('password', 'wrong-password')
                ->call('authenticate')
                ->assertHasErrors(['email']);
        }

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'secret123')
            ->call('authenticate')
            ->assertHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_user_can_switch_to_forgot_password_and_request_reset_link(): void
    {
        Notification::fake();
        config(['app.url' => 'https://portal.example.com']);

        $user = User::factory()->creator()->create();

        Livewire::test(Login::class)
            ->call('switchMode', 'forgot')
            ->assertSet('mode', 'forgot')
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertSet('mode', 'forgot_sent')
            ->assertSee('Cek Email Anda')
            ->assertSee('Inbox')
            ->assertSee('Spam')
            ->assertSee('15 menit')
            ->assertSee('Kembali ke Form Lupa Password');

        Notification::assertSentTo($user, AdminResetPasswordNotification::class, function (AdminResetPasswordNotification $notification) use ($user): bool {
            $mail = $notification->toMail($user);
            $html = view($mail->view[0], $mail->viewData)->render();
            $text = view($mail->view[1], $mail->viewData)->render();

            $this->assertStringContainsString('15 menit', $html);
            $this->assertStringContainsString($user->name, $html);
            $this->assertStringNotContainsStringIgnoringCase('laravel', $html);
            $this->assertStringContainsString('15 menit', $text);
            $this->assertStringStartsWith('https://portal.example.com/khabib/reset-password/', (string) $mail->actionUrl);

            return str_contains((string) $mail->actionUrl, 'signature=')
                && str_contains((string) $mail->actionUrl, 'expires=');
        });
    }

    public function test_forgot_password_sent_screen_enforces_one_minute_cooldown_and_allows_resend(): void
    {
        Notification::fake();

        $user = User::factory()->admin()->create();

        $component = Livewire::test(Login::class)
            ->call('switchMode', 'forgot')
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertSet('mode', 'forgot_sent');

        Notification::assertSentToTimes($user, AdminResetPasswordNotification::class, 1);

        // Resending immediately before 1 minute is blocked.
        $component->call('resendResetLink')
            ->assertHasErrors(['email']);

        Notification::assertSentToTimes($user, AdminResetPasswordNotification::class, 1);

        // After 1 minute passes, resending succeeds.
        $this->travel(61)->seconds();

        $component->call('resendResetLink')
            ->assertHasNoErrors()
            ->assertSet('mode', 'forgot_sent')
            ->assertSee('dikirim ulang');

        Notification::assertSentToTimes($user, AdminResetPasswordNotification::class, 2);

        // Clicking back to forgot-password returns cleanly to forgot form.
        $component->call('switchMode', 'forgot')
            ->assertSet('mode', 'forgot');

        // Fresh component (simulating page refresh) still enforces 1-minute backend cooldown.
        Livewire::test(Login::class)
            ->call('switchMode', 'forgot')
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertHasErrors(['email']);

        Notification::assertSentToTimes($user, AdminResetPasswordNotification::class, 2);
    }

    public function test_forgot_password_limits_to_five_emails_per_day_and_resets_on_next_date(): void
    {
        Notification::fake();

        $user = User::factory()->admin()->create();
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(10, 0, 0));

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            Livewire::test(Login::class)
                ->call('switchMode', 'forgot')
                ->set('email', $user->email)
                ->call('sendResetLink')
                ->assertHasNoErrors()
                ->assertSet('mode', 'forgot_sent')
                ->assertSee("{$attempt} / 5");

            if ($attempt < 5) {
                $this->travel(61)->seconds();
            }
        }

        Notification::assertSentToTimes($user, AdminResetPasswordNotification::class, 5);

        // Even later on the same date, a 6th email is blocked.
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(23, 59, 0));

        Livewire::test(Login::class)
            ->call('switchMode', 'forgot')
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertHasErrors(['email'])
            ->assertSee('maksimal 5 kali');

        Notification::assertSentToTimes($user, AdminResetPasswordNotification::class, 5);

        // On the next calendar date, sending is allowed again.
        $this->travelTo(now()->setDate(2026, 12, 19)->setTime(0, 0, 5));

        Livewire::test(Login::class)
            ->call('switchMode', 'forgot')
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertSet('mode', 'forgot_sent')
            ->assertSee('1 / 5');

        Notification::assertSentToTimes($user, AdminResetPasswordNotification::class, 6);
    }

    public function test_reset_password_email_notification_is_dispatched_to_queue(): void
    {
        Queue::fake();

        $user = User::factory()->admin()->create();

        Livewire::test(Login::class)
            ->call('switchMode', 'forgot')
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertSee('15 menit');

        Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) use ($user): bool {
            return $job->notification instanceof AdminResetPasswordNotification
                && $job->notification instanceof ShouldQueue
                && $job->notifiables->contains($user);
        });
    }

    public function test_unknown_email_fails_validation_and_does_not_send_reset_notification(): void
    {
        Notification::fake();

        Livewire::test(Login::class)
            ->call('switchMode', 'forgot')
            ->set('email', 'unknown@example.com')
            ->call('sendResetLink')
            ->assertHasErrors(['email'])
            ->assertSee('Email tidak terdaftar pada sistem.');

        Notification::assertNothingSent();
    }

    public function test_unsigned_or_expired_reset_link_redirects_to_forgot_password_with_error(): void
    {
        $user = User::factory()->superAdmin()->create();
        $token = Password::createToken($user);

        // Unsigned URL is rejected cleanly.
        $this->get(route('admin.password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertRedirect(route('admin.password.request'))
            ->assertSessionHas('error');

        // Signed URL expires after 15 minutes.
        $signedUrl = URL::temporarySignedRoute('admin.password.reset', now()->addMinutes(15), [
            'token' => $token,
            'email' => $user->email,
        ]);

        $this->travel(16)->minutes();

        $this->get($signedUrl)
            ->assertRedirect(route('admin.password.request'))
            ->assertSessionHas('error');

        // Token in password_reset_tokens also expires after 15 minutes.
        Livewire::withQueryParams(['email' => $user->email])
            ->test(ResetPasswordComponent::class, ['token' => $token])
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('resetPassword')
            ->assertHasErrors(['email']);
    }

    public function test_user_can_reset_password_and_logs_out_all_devices_and_browsers(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->superAdmin()->create([
            'password' => 'old-password-1',
            'remember_token' => 'old-remember-token',
        ]);

        // Simulate existing active sessions and Sanctum tokens across devices/browsers.
        $user->createToken('mobile-device');
        DB::table('sessions')->insert([
            [
                'id' => 'browser-session-1',
                'user_id' => $user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Chrome',
                'payload' => base64_encode('test'),
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'browser-session-2',
                'user_id' => $user->id,
                'ip_address' => '127.0.0.2',
                'user_agent' => 'Firefox',
                'payload' => base64_encode('test'),
                'last_activity' => now()->timestamp,
            ],
        ]);

        $token = Password::createToken($user);

        $signedUrl = URL::temporarySignedRoute('admin.password.reset', now()->addMinutes(15), [
            'token' => $token,
            'email' => $user->email,
        ]);

        $this->get($signedUrl)
            ->assertStatus(200)
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('Atur Ulang Password');

        // Reject weak numeric-only password.
        Livewire::withQueryParams(['email' => $user->email])
            ->test(ResetPasswordComponent::class, ['token' => $token])
            ->set('password', '12345678')
            ->set('password_confirmation', '12345678')
            ->call('resetPassword')
            ->assertHasErrors(['password']);

        // Valid strong password resets and invalidates all devices/browsers.
        Livewire::withQueryParams(['email' => $user->email])
            ->test(ResetPasswordComponent::class, ['token' => $token])
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.login'));

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('new-password-123', $fresh->password));
        $this->assertNotSame('old-remember-token', $fresh->remember_token);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertGuest();
    }

    public function test_dashboard_requires_authentication_and_supports_logout(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));

        $user = User::factory()->superAdmin()->create();

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertStatus(200)
            ->assertSee($user->name)
            ->assertSee('Super Admin');

        $this->actingAs($user);

        Livewire::test(Dashboard::class)
            ->call('logout')
            ->assertRedirect(route('admin.login'));

        $this->assertGuest();
    }
}
