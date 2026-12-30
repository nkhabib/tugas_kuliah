<?php

namespace Tests\Feature;

use App\Livewire\Member\Auth\Login as MemberLogin;
use App\Livewire\Member\Auth\Register as MemberRegister;
use App\Livewire\Member\Dashboard as MemberDashboard;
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
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteTwoUser;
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
            ->assertSee('Discord')
            ->assertSee('LinkedIn')
            ->assertDontSee('Facebook')
            ->assertDontSee('Instagram')
            ->assertDontSee('Laravel');

        $this->get(route('member.register'))
            ->assertOk()
            ->assertSee('Buat Akun Member')
            ->assertSee('Gmail')
            ->assertSee('GitHub')
            ->assertSee('Discord')
            ->assertSee('LinkedIn')
            ->assertDontSee('Facebook')
            ->assertDontSee('Instagram')
            ->assertDontSee('Laravel');
    }

    public function test_disabled_social_providers_are_blocked_on_direct_routes_and_hidden_on_dashboard(): void
    {
        Config::set('services.facebook.enabled', false);
        Config::set('services.instagram.enabled', false);

        $this->get(route('member.social.redirect', ['provider' => 'facebook']))
            ->assertRedirect(route('member.login'))
            ->assertSessionHas('error');

        $this->get(route('member.social.callback', ['provider' => 'instagram', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.login'))
            ->assertSessionHas('error');

        // Consume the redirected login error flash before checking the dashboard provider list.
        $this->get(route('member.login'))
            ->assertOk()
            ->assertSee('Instagram');

        $member = Member::factory()->create();

        $this->actingAs($member, 'member')
            ->get(route('member.dashboard'))
            ->assertOk()
            ->assertSee('Google (Gmail)')
            ->assertSee('GitHub')
            ->assertSee('Discord')
            ->assertSee('LinkedIn')
            ->assertDontSee('Facebook')
            ->assertDontSee('Instagram');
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
        Notification::fake();

        $this->configureSocialProvider('google');
        $this->configureSocialProvider('github');
        $this->configureSocialProvider('facebook');
        $this->configureSocialProvider('instagram');

        // 1. First login via verified Google creates a verified member.
        $this->mockSocialiteUser('google', 'google-100', 'Andi Google', 'andi@example.com', 'https://example.com/g.png', ['email_verified' => true]);

        $this->get(route('member.social.callback', ['provider' => 'google', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.dashboard'));

        $member = Member::query()->where('email', 'andi@example.com')->first();
        $this->assertNotNull($member);
        $this->assertNotNull($member->email_verified_at);
        $this->assertSame('google', $member->sso_provider);
        $this->assertAuthenticatedAs($member, 'member');

        $this->post(route('member.logout'));

        // 2. Subsequent login via GitHub (primary & verified email) auto-links to the verified member.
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

        // 3. Guest Facebook login with unverified email matching existing member is BLOCKED from auto-linking.
        $this->mockSocialiteUser('facebook', 'fb-300', 'Andi FB', 'andi@example.com', null);

        $this->get(route('member.social.callback', ['provider' => 'facebook', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.login'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('member_social_accounts', [
            'provider' => 'facebook',
            'provider_user_id' => 'fb-300',
        ]);

        // 4. Explicit linking from authenticated member session links Facebook & Instagram to the SAME member.
        $this->actingAs($member, 'member');
        $this->mockSocialiteUser('facebook', 'fb-300', 'Andi FB', 'andi@example.com', null);

        $this->get(route('member.social.callback', ['provider' => 'facebook', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.dashboard'));

        $this->assertDatabaseHas('member_social_accounts', [
            'member_id' => $member->id,
            'provider' => 'facebook',
            'provider_user_id' => 'fb-300',
        ]);

        $this->mockSocialiteUser('instagram', 'ig-400', 'andi_ig', null, 'https://example.com/ig.png');

        $this->get(route('member.social.callback', ['provider' => 'instagram', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.dashboard'));

        $this->assertSame(1, Member::query()->where('email', 'andi@example.com')->count());
        $this->assertDatabaseHas('member_social_accounts', [
            'member_id' => $member->id,
            'provider' => 'instagram',
            'provider_user_id' => 'ig-400',
            'provider_email' => null,
        ]);

        $this->post(route('member.logout'));

        // 5. Guest Instagram login without email still creates a standalone member account.
        $this->mockSocialiteUser('instagram', 'ig-500', 'budi_ig', null, 'https://example.com/ig2.png');

        $this->get(route('member.social.callback', ['provider' => 'instagram', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.dashboard'));

        $igMember = Member::query()->where('sso_provider', 'instagram')->first();
        $this->assertNotNull($igMember);
        $this->assertNull($igMember->email);
        $this->assertSame('budi_ig', $igMember->name);
    }

    public function test_socialite_blocks_unverified_google_and_unverified_existing_account_auto_link(): void
    {
        Notification::fake();

        $this->configureSocialProvider('google');
        $this->configureSocialProvider('facebook');

        $verifiedMember = Member::factory()->create([
            'email' => 'korban@example.com',
            'email_verified_at' => now(),
        ]);

        // Google with email_verified = false must NOT auto-link.
        $this->mockSocialiteUser('google', 'google-unverified', 'Fake Google', 'korban@example.com', null, ['email_verified' => false]);

        $this->get(route('member.social.callback', ['provider' => 'google', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.login'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('member_social_accounts', [
            'member_id' => $verifiedMember->id,
            'provider' => 'google',
        ]);

        // Verified Google must NOT silently merge into an unverified local email+password account.
        $unverifiedMember = Member::factory()->create([
            'email' => 'belumverif@example.com',
            'email_verified_at' => null,
        ]);

        $this->mockSocialiteUser('google', 'google-ok', 'Real Google', 'belumverif@example.com', null, ['email_verified' => true]);

        $this->get(route('member.social.callback', ['provider' => 'google', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.login'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('member_social_accounts', [
            'member_id' => $unverifiedMember->id,
            'provider' => 'google',
        ]);

        // New member via Facebook (unverified email) starts unverified and receives verification email.
        $this->mockSocialiteUser('facebook', 'fb-new', 'Baru FB', 'barufb@example.com', null);

        $this->get(route('member.social.callback', ['provider' => 'facebook', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.verification.notice'));

        $fbMember = Member::query()->where('email', 'barufb@example.com')->firstOrFail();
        $this->assertNull($fbMember->email_verified_at);
        Notification::assertSentTo($fbMember, MemberVerifyEmailNotification::class);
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

    public function test_facebook_redirect_uses_callback_route_fallback_and_valid_scopes(): void
    {
        Config::set('app.url', 'http://127.0.0.1:8003/');
        Config::set('services.facebook.enabled', true);
        Config::set('services.facebook.client_id', 'test-fb-id');
        Config::set('services.facebook.client_secret', 'test-fb-secret');
        Config::set('services.facebook.redirect', '');

        $response = $this->get('http://127.0.0.1:8003/member/auth/facebook/redirect');
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://www.facebook.com/', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('http://127.0.0.1:8003/member/auth/facebook/callback', $query['redirect_uri'] ?? null);
        $scopes = explode(',', (string) ($query['scope'] ?? ''));
        $this->assertContains('public_profile', $scopes);
        $this->assertContains('email', $scopes);
    }

    public function test_discord_redirect_and_verified_email_rules(): void
    {
        Notification::fake();

        Config::set('app.url', 'http://127.0.0.1:8003/');
        Config::set('services.discord.enabled', true);
        Config::set('services.discord.client_id', 'test-discord-id');
        Config::set('services.discord.client_secret', 'test-discord-secret');
        Config::set('services.discord.redirect', '');

        $response = $this->get('http://127.0.0.1:8003/member/auth/discord/redirect');
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://discord.com/api/oauth2/authorize', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('http://127.0.0.1:8003/member/auth/discord/callback', $query['redirect_uri'] ?? null);
        $this->assertArrayNotHasKey('prompt', $query);

        $scopes = explode(' ', (string) ($query['scope'] ?? ''));
        $this->assertContains('identify', $scopes);
        $this->assertContains('email', $scopes);

        // Verified Discord email auto-links cleanly to an existing verified member.
        $existing = Member::factory()->create([
            'email' => 'gamer@example.com',
            'email_verified_at' => now(),
        ]);

        $this->mockSocialiteUser('discord', 'disc-1', 'Gamer', 'gamer@example.com', 'https://cdn.discordapp.com/avatars/1/a.jpg', ['verified' => true]);

        $this->get(route('member.social.callback', ['provider' => 'discord', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.dashboard'));

        $this->assertDatabaseHas('member_social_accounts', [
            'member_id' => $existing->id,
            'provider' => 'discord',
            'provider_user_id' => 'disc-1',
        ]);

        $this->post(route('member.logout'));

        // Unverified Discord email is blocked from auto-linking to an existing account.
        Member::factory()->create([
            'email' => 'target@example.com',
            'email_verified_at' => now(),
        ]);

        $this->mockSocialiteUser('discord', 'disc-2', 'Fake', 'target@example.com', null, ['verified' => false]);

        $this->get(route('member.social.callback', ['provider' => 'discord', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.login'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('member_social_accounts', [
            'provider' => 'discord',
            'provider_user_id' => 'disc-2',
        ]);

        // New member with unverified Discord email starts unverified and gets verification email.
        $this->mockSocialiteUser('discord', 'disc-3', 'BaruDisc', 'barudisc@example.com', null, ['verified' => false]);

        $this->get(route('member.social.callback', ['provider' => 'discord', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.verification.notice'));

        $discMember = Member::query()->where('email', 'barudisc@example.com')->firstOrFail();
        $this->assertNull($discMember->email_verified_at);
        Notification::assertSentTo($discMember, MemberVerifyEmailNotification::class);
    }

    public function test_linkedin_redirect_and_verified_email_rules(): void
    {
        Notification::fake();

        Config::set('app.url', 'http://127.0.0.1:8003/');
        Config::set('services.linkedin-openid.enabled', true);
        Config::set('services.linkedin-openid.client_id', 'test-li-id');
        Config::set('services.linkedin-openid.client_secret', 'test-li-secret');
        Config::set('services.linkedin-openid.redirect', '');

        $response = $this->get('http://127.0.0.1:8003/member/auth/linkedin/redirect');
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://www.linkedin.com/oauth/v2/authorization', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('http://127.0.0.1:8003/member/auth/linkedin/callback', $query['redirect_uri'] ?? null);

        $scopes = explode(' ', (string) ($query['scope'] ?? ''));
        $this->assertContains('openid', $scopes);
        $this->assertContains('profile', $scopes);
        $this->assertContains('email', $scopes);

        // Verified LinkedIn email auto-links cleanly to an existing verified member.
        $existing = Member::factory()->create([
            'email' => 'pro@example.com',
            'email_verified_at' => now(),
        ]);

        $this->mockSocialiteUser('linkedin-openid', 'li-1', 'Pro User', 'pro@example.com', 'https://media.licdn.com/p.jpg', ['email_verified' => true]);

        $this->get(route('member.social.callback', ['provider' => 'linkedin', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.dashboard'));

        $this->assertDatabaseHas('member_social_accounts', [
            'member_id' => $existing->id,
            'provider' => 'linkedin',
            'provider_user_id' => 'li-1',
        ]);

        $this->post(route('member.logout'));

        // Unverified LinkedIn email is blocked from guest auto-linking.
        Member::factory()->create([
            'email' => 'target-li@example.com',
            'email_verified_at' => now(),
        ]);

        $this->mockSocialiteUser('linkedin-openid', 'li-2', 'Fake LI', 'target-li@example.com', null, ['email_verified' => false]);

        $this->get(route('member.social.callback', ['provider' => 'linkedin', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.login'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('member_social_accounts', [
            'provider' => 'linkedin',
            'provider_user_id' => 'li-2',
        ]);

        // New member with unverified LinkedIn email starts unverified and receives verification email.
        $this->mockSocialiteUser('linkedin-openid', 'li-3', 'BaruLI', 'baruli@example.com', null, ['email_verified' => false]);

        $this->get(route('member.social.callback', ['provider' => 'linkedin', 'code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('member.verification.notice'));

        $liMember = Member::query()->where('email', 'baruli@example.com')->firstOrFail();
        $this->assertNull($liMember->email_verified_at);
        Notification::assertSentTo($liMember, MemberVerifyEmailNotification::class);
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

    public function test_member_dashboard_displays_dummy_insights_and_interactive_state(): void
    {
        $member = Member::factory()->create([
            'name' => 'Rina Pembaca',
        ]);

        $this->actingAs($member, 'member')
            ->get(route('member.dashboard'))
            ->assertOk()
            ->assertSee('Halo, Rina Pembaca!')
            ->assertSee('Pratinjau Data Dummy')
            ->assertSee('Artikel Disimpan')
            ->assertSee('Tema Menarik untuk Anda')
            ->assertSee('Lanjutkan Membaca')
            ->assertSee('Rekomendasi Menarik untuk Anda')
            ->assertDontSee('Laravel');

        Livewire::actingAs($member, 'member')
            ->test(MemberDashboard::class)
            ->assertSet('activeTab', 'overview')
            ->assertCount('savedIds', 6)
            ->call('toggleSave', 107)
            ->assertCount('savedIds', 7)
            ->call('toggleSave', 101)
            ->assertCount('savedIds', 6)
            ->call('toggleTopic', 'sains')
            ->assertSee('Sains')
            ->call('setTab', 'saved')
            ->assertSet('activeTab', 'saved')
            ->assertSee('Daftar Artikel Disimpan')
            ->call('setSavedCategoryFilter', 'bisnis')
            ->assertSee('Membangun Portofolio Karier Teknologi yang Relevan bagi Rekruter')
            ->call('setTab', 'history')
            ->assertSet('activeTab', 'history')
            ->assertSee('Riwayat Baca Terakhir');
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
        Config::set("services.{$provider}.enabled", true);
        Config::set("services.{$provider}.client_id", "test-{$provider}-id");
        Config::set("services.{$provider}.client_secret", "test-{$provider}-secret");
        Config::set("services.{$provider}.redirect", "http://localhost/member/auth/{$provider}/callback");
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function mockSocialiteUser(
        string $provider,
        string $id,
        string $name,
        ?string $email,
        ?string $avatar,
        array $raw = [],
    ): void {
        $socialUser = new SocialiteTwoUser;
        $socialUser->setRaw($raw)->map([
            'id' => $id,
            'name' => $name,
            'nickname' => $name,
            'email' => $email,
            'avatar' => $avatar,
        ]);

        $driver = Mockery::mock(SocialiteProviderContract::class);
        $driver->shouldReceive('user')->once()->andReturn($socialUser);

        Socialite::shouldReceive('driver')->with($provider)->once()->andReturn($driver);
    }
}
