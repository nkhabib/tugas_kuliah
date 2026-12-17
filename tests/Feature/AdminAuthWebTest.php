<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Admin\Auth\Login;
use App\Livewire\Admin\Auth\ResetPassword as ResetPasswordComponent;
use App\Livewire\Admin\Dashboard;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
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

        $user = User::factory()->creator()->create();

        Livewire::test(Login::class)
            ->call('switchMode', 'forgot')
            ->assertSet('mode', 'forgot')
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertSee('tautan reset password telah dikirim');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $mail = $notification->toMail($user);
            $expectedUrl = route('admin.password.reset', [
                'token' => $notification->token,
                'email' => $user->getEmailForPasswordReset(),
            ]);

            return $mail->actionUrl === $expectedUrl;
        });
    }

    public function test_unknown_email_does_not_send_reset_notification_but_shows_safe_message(): void
    {
        Notification::fake();

        Livewire::test(Login::class)
            ->call('switchMode', 'forgot')
            ->set('email', 'unknown@example.com')
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertSee('tautan reset password telah dikirim');

        Notification::assertNothingSent();
    }

    public function test_user_can_reset_password_via_livewire_page(): void
    {
        $user = User::factory()->superAdmin()->create([
            'password' => 'old-password',
        ]);

        $token = Password::createToken($user);

        $this->get(route('admin.password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertStatus(200)
            ->assertSee('Atur Ulang Password');

        Livewire::withQueryParams(['email' => $user->email])
            ->test(ResetPasswordComponent::class, ['token' => $token])
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.login'));

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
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
