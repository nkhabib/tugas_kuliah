<?php

namespace Tests\Feature;

use App\Livewire\Member\Auth\Login as MemberLogin;
use App\Livewire\Member\Auth\Register as MemberRegister;
use App\Models\Member;
use App\Models\User;
use App\Notifications\MemberVerifyEmailNotification;
use App\Support\ActivityLogSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Socialite\Contracts\Provider as SocialiteProviderContract;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class MemberAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Generate ephemeral RSA keys so Passport guard tests never depend on local storage/*.key files.
        $keyPair = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        openssl_pkey_export($keyPair, $privateKey);
        $publicKeyDetails = openssl_pkey_get_details($keyPair);

        Config::set('passport.private_key', $privateKey);
        Config::set('passport.public_key', $publicKeyDetails['key']);
    }

    public function test_member_auth_pages_render_without_laravel_branding(): void
    {
        $this->get(route('member.login'))
            ->assertOk()
            ->assertSee('Masuk ke Akun Member')
            ->assertSee('Gmail')
            ->assertSee('GitHub')
            ->assertSee('Facebook')
            ->assertSee('Instagram')
            ->assertDontSee('Laravel');

        $this->get(route('member.register'))
            ->assertOk()
            ->assertSee('Buat Akun Member')
            ->assertSee('Gmail')
            ->assertSee('GitHub')
            ->assertSee('Facebook')
            ->assertSee('Instagram')
            ->assertDontSee('Laravel');
    }

    public function test_member_can_register_via_livewire_and_cannot_access_admin_panel(): void
    {
        Notification::fake();

        Livewire::test(MemberRegister::class)
            ->set('name', 'Budi Santoso')
            ->set('email', 'budi@example.com')
            ->set('password', 'Rahasia123')
            ->set('password_confirmation', 'Rahasia123')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('member.verification.notice'));

        $member = Member::query()->where('email', 'budi@example.com')->first();
        $this->assertNotNull($member);
        $this->assertNull($member->email_verified_at);
        $this->assertSame('passport', $member->sso_provider);
        $this->assertAuthenticatedAs($member, 'member');
        $this->assertGuest('web');

        Notification::assertSentTo($member, MemberVerifyEmailNotification::class);

        // Unverified member is gated away from dashboard until email verification completes.
        $this->get(route('member.dashboard'))
            ->assertRedirect(route('member.verification.notice'));

        // Member session must never grant access to /khabib admin panel.
        $adminResponse = $this->get(route('admin.dashboard'));
        $this->assertTrue(in_array($adminResponse->getStatusCode(), [302, 403], true));

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'member_auth',
            'event' => 'registered',
            'subject_type' => Member::class,
            'subject_id' => $member->id,
        ]);
    }

    public function test_member_can_login_and_logout_via_member_guard(): void
    {
        $member = Member::factory()->create([
            'email' => 'siti@example.com',
            'password' => 'Password123',
        ]);

        Livewire::test(MemberLogin::class)
            ->set('email', 'siti@example.com')
            ->set('password', 'Password123')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect(route('member.dashboard'));

        $this->assertAuthenticatedAs($member, 'member');

        $this->get(route('member.dashboard'))
            ->assertOk()
            ->assertSee($member->name)
            ->assertDontSee('Laravel');

        $this->post(route('member.logout'))
            ->assertRedirect(route('member.login'));

        $this->assertGuest('member');

        $this->get(route('member.dashboard'))
            ->assertRedirect(route('member.login'));

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'member_auth',
            'event' => 'login',
            'subject_type' => Member::class,
            'subject_id' => $member->id,
        ]);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'member_auth',
            'event' => 'logout',
            'subject_type' => Member::class,
            'subject_id' => $member->id,
        ]);
    }

    public function test_inactive_member_cannot_login(): void
    {
        Member::factory()->inactive()->create([
            'email' => 'nonaktif@example.com',
            'password' => 'Password123',
        ]);

        Livewire::test(MemberLogin::class)
            ->set('email', 'nonaktif@example.com')
            ->set('password', 'Password123')
            ->call('authenticate')
            ->assertHasErrors(['email']);

        $this->assertGuest('member');
    }

    public function test_socialite_callback_creates_and_links_accounts_across_providers(): void
    {
        $this->configureSocialProvider('google');
        $this->configureSocialProvider('github');
        $this->configureSocialProvider('facebook');
        $this->configureSocialProvider('instagram');

        // 1. First login via Google creates a new member.
        $this->mockSocialiteUser('google', 'google-100', 'Andi Google', 'andi@example.com', 'https://example.com/g.png');

        $this->get(route('member.social.callback', ['provider' => 'google', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.dashboard'));

        $member = Member::query()->where('email', 'andi@example.com')->first();
        $this->assertNotNull($member);
        $this->assertSame('google', $member->sso_provider);
        $this->assertAuthenticatedAs($member, 'member');

        $this->post(route('member.logout'));

        // 2. Subsequent login via GitHub with same email links to the existing member.
        $this->mockSocialiteUser('github', 'gh-200', 'Andi GitHub', 'andi@example.com', 'https://example.com/gh.png');

        $this->get(route('member.social.callback', ['provider' => 'github', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.dashboard'));

        $this->assertSame(1, Member::query()->where('email', 'andi@example.com')->count());
        $this->assertDatabaseHas('member_social_accounts', [
            'member_id' => $member->id,
            'provider' => 'github',
            'provider_user_id' => 'gh-200',
        ]);

        $this->post(route('member.logout'));

        // 3. Facebook login with same email links cleanly.
        $this->mockSocialiteUser('facebook', 'fb-300', 'Andi FB', 'andi@example.com', null);

        $this->get(route('member.social.callback', ['provider' => 'facebook', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.dashboard'));

        $this->assertDatabaseHas('member_social_accounts', [
            'member_id' => $member->id,
            'provider' => 'facebook',
            'provider_user_id' => 'fb-300',
        ]);

        $this->post(route('member.logout'));

        // 4. Instagram login without email still creates a valid member account.
        $this->mockSocialiteUser('instagram', 'ig-400', 'andi_ig', null, 'https://example.com/ig.png');

        $this->get(route('member.social.callback', ['provider' => 'instagram', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.dashboard'));

        $this->assertDatabaseHas('member_social_accounts', [
            'provider' => 'instagram',
            'provider_user_id' => 'ig-400',
            'provider_email' => null,
        ]);

        $igMember = Member::query()->where('sso_provider', 'instagram')->first();
        $this->assertNotNull($igMember);
        $this->assertNull($igMember->email);
        $this->assertSame('andi_ig', $igMember->name);
    }

    public function test_socialite_unconfigured_provider_redirects_with_safe_error(): void
    {
        Config::set('services.google.client_id', '');
        Config::set('services.google.client_secret', '');
        Config::set('services.google.redirect', '');

        $this->get(route('member.social.redirect', ['provider' => 'google']))
            ->assertRedirect(route('member.login'))
            ->assertSessionHas('error');
    }

    public function test_socialite_uses_callback_route_fallback_when_redirect_env_is_empty(): void
    {
        Config::set('app.url', 'http://127.0.0.1:8003/');
        Config::set('services.google.client_id', 'test-google-id');
        Config::set('services.google.client_secret', 'test-google-secret');
        Config::set('services.google.redirect', '');

        $response = $this->get('http://127.0.0.1:8003/member/auth/google/redirect');
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/auth', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('http://127.0.0.1:8003/member/auth/google/callback', $query['redirect_uri'] ?? null);
        $this->assertSame('select_account', $query['prompt'] ?? null);
    }

    public function test_socialite_callback_exception_is_logged_safely_without_leaking_internal_error(): void
    {
        Log::spy();
        $this->configureSocialProvider('github');

        $driver = Mockery::mock(SocialiteProviderContract::class);
        $driver->shouldReceive('user')->once()->andThrow(new RuntimeException('sensitive oauth secret failure'));

        Socialite::shouldReceive('driver')->with('github')->once()->andReturn($driver);

        $this->get(route('member.social.callback', ['provider' => 'github', 'code' => 'bad', 'state' => 'xyz']))
            ->assertRedirect(route('member.login'))
            ->assertSessionHas('error');

        $errorMessage = (string) session('error');
        $this->assertStringNotContainsString('sensitive oauth secret failure', $errorMessage);

        Log::shouldHaveReceived('error')->once();
    }

    public function test_member_api_register_and_passport_protected_endpoints(): void
    {
        $response = $this->postJson('/api/member/register', [
            'name' => 'Rina API',
            'email' => 'rina@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'rina@example.com')
            ->assertJsonPath('data.sso_provider', 'passport');

        $this->getJson('/api/member/me')->assertUnauthorized();

        $member = Member::query()->where('email', 'rina@example.com')->firstOrFail();

        Passport::actingAs($member, ['member:read'], 'member-api');

        // Unverified email member is gated from /api/member/me.
        $this->getJson('/api/member/me')
            ->assertForbidden();

        $member->markEmailAsVerified();

        $this->getJson('/api/member/me')
            ->assertOk()
            ->assertJsonPath('data.sub', (string) $member->id)
            ->assertJsonPath('data.email', 'rina@example.com');

        $this->postJson('/api/member/logout')
            ->assertOk();
    }

    public function test_admin_user_cannot_authenticate_member_passport_endpoint_and_oauth_redirects_to_member_login(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin, 'web');

        // Member routes remain isolated from admin web session.
        $this->get(route('member.dashboard'))->assertRedirect(route('member.login'));

        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
            name: 'Mobile App Test',
            redirectUris: ['com.example.app:/oauth2redirect'],
            confidential: false,
            user: null,
            enableDeviceFlow: false,
        );

        $codeVerifier = str_repeat('a', 64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        $authorizeUrl = '/oauth/authorize?'.http_build_query([
            'client_id' => $client->getKey(),
            'redirect_uri' => 'com.example.app:/oauth2redirect',
            'response_type' => 'code',
            'scope' => 'member:read',
            'state' => 'state-123',
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]);

        // Unauthenticated member on /oauth/authorize must go to member login, not /khabib/login.
        $this->get($authorizeUrl)->assertRedirect(route('member.login'));

        // Authenticated member sees branded consent screen without Laravel branding.
        $member = Member::factory()->create();
        $this->actingAs($member, 'member')
            ->get($authorizeUrl)
            ->assertOk()
            ->assertSee('Izinkan Akses Aplikasi?')
            ->assertSee('Mobile App Test')
            ->assertDontSee('Laravel');
    }

    public function test_activity_log_sanitizer_strips_oauth_and_oidc_sensitive_keys(): void
    {
        $sanitized = ActivityLogSanitizer::sanitizePayload([
            'email' => 'member@example.com',
            'id_token' => 'secret-id-token',
            'access_token' => 'secret-access-token',
            'refresh_token' => 'secret-refresh-token',
            'client_secret' => 'secret-client',
            'code_verifier' => 'secret-verifier',
            'authorization_code' => 'secret-auth-code',
            'code' => 'secret-code',
            'logout_token' => 'secret-logout',
        ]);

        $this->assertSame(['email' => 'member@example.com'], $sanitized);
        $this->assertSame(0, Activity::query()->count());
    }

    private function configureSocialProvider(string $provider): void
    {
        Config::set("services.{$provider}.client_id", "test-{$provider}-id");
        Config::set("services.{$provider}.client_secret", "test-{$provider}-secret");
        Config::set("services.{$provider}.redirect", "http://localhost/member/auth/{$provider}/callback");
    }

    private function mockSocialiteUser(
        string $provider,
        string $id,
        string $name,
        ?string $email,
        ?string $avatar,
    ): void {
        $socialUser = Mockery::mock(SocialiteUserContract::class);
        $socialUser->shouldReceive('getId')->andReturn($id);
        $socialUser->shouldReceive('getName')->andReturn($name);
        $socialUser->shouldReceive('getNickname')->andReturn($name);
        $socialUser->shouldReceive('getEmail')->andReturn($email);
        $socialUser->shouldReceive('getAvatar')->andReturn($avatar);

        $driver = Mockery::mock(SocialiteProviderContract::class);
        $driver->shouldReceive('user')->once()->andReturn($socialUser);

        Socialite::shouldReceive('driver')->with($provider)->once()->andReturn($driver);
    }
}
