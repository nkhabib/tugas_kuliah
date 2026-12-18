<?php

namespace Tests\Feature;

use App\Livewire\Admin\Auth\Login;
use App\Models\User;
use App\Services\Recaptcha\RecaptchaContract;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RecaptchaVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function enableRecaptcha(): void
    {
        config([
            'services.recaptcha.enabled' => true,
            'services.recaptcha.site_key' => 'test-site-key',
            'services.recaptcha.secret_key' => 'test-secret-key',
            'services.recaptcha.verify_url' => 'https://www.google.com/recaptcha/api/siteverify',
        ]);
    }

    public function test_login_page_loads_centered_recaptcha_v2_widget_only_when_enabled(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertDontSee('google.com/recaptcha/api.js')
            ->assertDontSee('grecaptcha.render');

        $this->enableRecaptcha();

        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('https://www.google.com/recaptcha/api.js?onload=__onRecaptchaLoad&render=explicit', false)
            ->assertSee('grecaptcha.render', false)
            ->assertSee('flex flex-col items-center justify-center', false);
    }

    #[DataProvider('disabledFlagProvider')]
    public function test_recaptcha_is_disabled_when_flag_is_false_or_zero(mixed $flag): void
    {
        Http::preventStrayRequests();

        config([
            'services.recaptcha.enabled' => filter_var($flag, FILTER_VALIDATE_BOOLEAN),
            'services.recaptcha.site_key' => 'test-site-key',
            'services.recaptcha.secret_key' => 'test-secret-key',
        ]);

        $service = app(RecaptchaContract::class);
        $this->assertFalse($service->isEnabled());
        $this->assertTrue($service->verify(null));

        $user = User::factory()->admin()->create([
            'password' => 'secret123',
        ]);

        $this->get(route('admin.login'))
            ->assertOk()
            ->assertDontSee('google.com/recaptcha/api.js');

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'secret123')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function disabledFlagProvider(): array
    {
        return [
            'boolean false' => [false],
            'string false' => ['false'],
            'integer zero' => [0],
            'string zero' => ['0'],
        ];
    }

    public function test_login_fails_when_recaptcha_token_is_missing(): void
    {
        Http::preventStrayRequests();
        $this->enableRecaptcha();

        $user = User::factory()->admin()->create([
            'password' => 'secret123',
        ]);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'secret123')
            ->call('authenticate')
            ->assertHasErrors(['recaptchaToken'])
            ->assertDispatched('recaptcha-reset');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_login_succeeds_with_valid_recaptcha_v2_response(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'www.google.com/recaptcha/api/siteverify' => Http::response([
                'success' => true,
                'challenge_ts' => '2026-12-18T03:40:00Z',
                'hostname' => 'localhost',
            ]),
        ]);

        $this->enableRecaptcha();

        $user = User::factory()->admin()->create([
            'password' => 'secret123',
        ]);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'secret123')
            ->set('recaptchaToken', 'valid-v2-token')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://www.google.com/recaptcha/api/siteverify'
                && $request['secret'] === 'test-secret-key'
                && $request['response'] === 'valid-v2-token';
        });
    }

    public function test_login_dispatches_recaptcha_reset_when_credentials_fail(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true]),
        ]);

        $this->enableRecaptcha();

        $user = User::factory()->admin()->create([
            'password' => 'secret123',
        ]);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'wrong-password')
            ->set('recaptchaToken', 'valid-v2-token')
            ->call('authenticate')
            ->assertHasErrors(['email'])
            ->assertDispatched('recaptcha-reset');

        $this->assertGuest();
    }

    public function test_login_rejects_failed_verification_and_connection_failure(): void
    {
        Http::preventStrayRequests();
        $this->enableRecaptcha();

        $user = User::factory()->admin()->create([
            'password' => 'secret123',
        ]);

        Http::fake([
            'www.google.com/recaptcha/api/siteverify' => Http::response(['success' => false]),
        ]);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'secret123')
            ->set('recaptchaToken', 'invalid-token')
            ->call('authenticate')
            ->assertHasErrors(['recaptchaToken'])
            ->assertDispatched('recaptcha-reset');

        $this->assertGuest();

        Http::fake([
            'www.google.com/recaptcha/api/siteverify' => Http::failedConnection(),
        ]);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'secret123')
            ->set('recaptchaToken', 'token-connection-error')
            ->call('authenticate')
            ->assertHasErrors(['recaptchaToken'])
            ->assertDispatched('recaptcha-reset');

        $this->assertGuest();
    }

    public function test_forgot_password_verifies_recaptcha_when_enabled(): void
    {
        Notification::fake();
        Http::preventStrayRequests();
        $this->enableRecaptcha();

        $user = User::factory()->creator()->create();

        Http::fake([
            'www.google.com/recaptcha/api/siteverify' => Http::sequence()
                ->push(['success' => false])
                ->push(['success' => true]),
        ]);

        Livewire::test(Login::class)
            ->call('switchMode', 'forgot')
            ->set('email', $user->email)
            ->set('recaptchaToken', 'bad-token')
            ->call('sendResetLink')
            ->assertHasErrors(['recaptchaToken'])
            ->assertDispatched('recaptcha-reset');

        Notification::assertNothingSent();

        Livewire::test(Login::class)
            ->call('switchMode', 'forgot')
            ->set('email', $user->email)
            ->set('recaptchaToken', 'good-token')
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertDispatched('recaptcha-reset')
            ->assertSee('tautan reset password telah dikirim');

        Notification::assertSentTo($user, ResetPassword::class);
    }
}
