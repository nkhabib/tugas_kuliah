<?php

namespace Tests\Feature;

use App\Livewire\Member\Auth\Login as MemberLogin;
use App\Livewire\Member\Auth\Register as MemberRegister;
use App\Livewire\Member\Auth\VerifyEmail;
use App\Models\Member;
use App\Notifications\MemberVerifyEmailNotification;
use App\Support\EmailVerificationLimiter;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use Tests\TestCase;

class MemberEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $keyPair = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        openssl_pkey_export($keyPair, $privateKey);
        $publicKeyDetails = openssl_pkey_get_details($keyPair);

        Config::set('passport.private_key', $privateKey);
        Config::set('passport.public_key', $publicKeyDetails['key']);
        Config::set('app.url', 'https://portal.example.com');
    }

    public function test_email_registration_sends_queued_verification_notification_and_blocks_dashboard(): void
    {
        Notification::fake();

        Livewire::test(MemberRegister::class)
            ->set('name', 'Dewi Lestari')
            ->set('email', 'dewi@example.com')
            ->set('password', 'Password123')
            ->set('password_confirmation', 'Password123')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('member.verification.notice'));

        $member = Member::query()->where('email', 'dewi@example.com')->firstOrFail();

        $this->assertNull($member->email_verified_at);
        $this->assertSame(1, EmailVerificationLimiter::dailyCount('dewi@example.com'));
        $this->assertGreaterThan(0, EmailVerificationLimiter::remainingCooldownSeconds('dewi@example.com'));

        Notification::assertSentTo($member, MemberVerifyEmailNotification::class, function (MemberVerifyEmailNotification $notification) use ($member): bool {
            $mail = $notification->toMail($member);
            $html = view($mail->view[0], $mail->viewData)->render();
            $text = view($mail->view[1], $mail->viewData)->render();

            $this->assertStringContainsString('https://portal.example.com/member/email/verify/'.$member->id.'/', $mail->viewData['verificationUrl']);
            $this->assertStringNotContainsString('Laravel', $html);
            $this->assertStringNotContainsString('Laravel', $text);

            return true;
        });

        $this->get(route('member.dashboard'))
            ->assertRedirect(route('member.verification.notice'));

        $this->get(route('member.verification.notice'))
            ->assertOk()
            ->assertSee('dewi@example.com')
            ->assertSee('1 / 5')
            ->assertDontSee('Laravel');
    }

    public function test_unverified_member_login_redirects_to_verification_notice_and_api_returns_403(): void
    {
        $member = Member::factory()->create([
            'email' => 'belum@example.com',
            'email_verified_at' => null,
            'password' => 'Password123',
        ]);

        Livewire::test(MemberLogin::class)
            ->set('email', 'belum@example.com')
            ->set('password', 'Password123')
            ->call('authenticate')
            ->assertRedirect(route('member.verification.notice'));

        Passport::actingAs($member, ['member:read'], 'member-api');

        $this->getJson('/api/member/me')
            ->assertForbidden();
    }

    public function test_valid_signed_link_verifies_member_email_and_sets_no_referrer_header(): void
    {
        Event::fake([Verified::class]);

        $member = Member::factory()->create([
            'email' => 'verified@example.com',
            'email_verified_at' => null,
        ]);

        $signedUrl = URL::temporarySignedRoute(
            'member.verification.verify',
            now()->addMinutes(60),
            [
                'id' => $member->id,
                'hash' => sha1($member->getEmailForVerification()),
            ],
        );

        $response = $this->actingAs($member, 'member')->get($signedUrl);

        $response->assertRedirect(route('member.dashboard'))
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSessionHas('status');

        $member->refresh();
        $this->assertNotNull($member->email_verified_at);

        Event::assertDispatched(Verified::class, static fn (Verified $event): bool => $event->user->is($member));

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'member_auth',
            'event' => 'email_verified',
            'subject_type' => Member::class,
            'subject_id' => $member->id,
        ]);

        $this->actingAs($member, 'member')
            ->get(route('member.dashboard'))
            ->assertOk();

        // Clicking the same link again is idempotent and safe.
        $this->actingAs($member, 'member')
            ->get($signedUrl)
            ->assertRedirect(route('member.dashboard'))
            ->assertSessionHas('status', 'Email akun member Anda sudah terverifikasi sebelumnya.');
    }

    public function test_valid_signed_link_works_when_logged_out_and_redirects_to_login(): void
    {
        $member = Member::factory()->create([
            'email' => 'lintas@example.com',
            'email_verified_at' => null,
        ]);

        $signedUrl = URL::temporarySignedRoute(
            'member.verification.verify',
            now()->addMinutes(60),
            [
                'id' => $member->id,
                'hash' => sha1($member->getEmailForVerification()),
            ],
        );

        $this->get($signedUrl)
            ->assertRedirect(route('member.login'))
            ->assertSessionHas('status');

        $this->assertNotNull($member->fresh()->email_verified_at);
    }

    public function test_tampered_expired_or_wrong_hash_link_does_not_verify_email(): void
    {
        $member = Member::factory()->create([
            'email' => 'aman@example.com',
            'email_verified_at' => null,
        ]);

        $expiredUrl = URL::temporarySignedRoute(
            'member.verification.verify',
            now()->subMinute(),
            [
                'id' => $member->id,
                'hash' => sha1($member->getEmailForVerification()),
            ],
        );

        $this->actingAs($member, 'member')
            ->get($expiredUrl)
            ->assertRedirect(route('member.verification.notice'))
            ->assertSessionHas('error');

        $this->assertNull($member->fresh()->email_verified_at);

        $wrongHashUrl = URL::temporarySignedRoute(
            'member.verification.verify',
            now()->addMinutes(60),
            [
                'id' => $member->id,
                'hash' => sha1('other@example.com'),
            ],
        );

        $this->actingAs($member, 'member')
            ->get($wrongHashUrl)
            ->assertRedirect(route('member.verification.notice'))
            ->assertSessionHas('error');

        $this->assertNull($member->fresh()->email_verified_at);
    }

    public function test_resend_enforces_one_minute_cooldown_and_five_per_day_limit(): void
    {
        Notification::fake();

        $member = Member::factory()->create([
            'email' => 'kuota@example.com',
            'email_verified_at' => null,
        ]);

        $this->actingAs($member, 'member');

        // Send #1 succeeds.
        Livewire::test(VerifyEmail::class)
            ->call('resend')
            ->assertSet('feedbackType', 'success')
            ->assertSet('dailyCount', 1);

        Notification::assertSentToTimes($member, MemberVerifyEmailNotification::class, 1);

        // Immediate resend blocked by 1-minute cooldown.
        Livewire::test(VerifyEmail::class)
            ->call('resend')
            ->assertSet('feedbackType', 'error')
            ->assertSet('dailyCount', 1);

        Notification::assertSentToTimes($member, MemberVerifyEmailNotification::class, 1);

        // Complete sends #2 through #5, each after 61 seconds.
        for ($attempt = 2; $attempt <= 5; $attempt++) {
            $this->travel(61)->seconds();

            Livewire::test(VerifyEmail::class)
                ->call('resend')
                ->assertSet('feedbackType', 'success')
                ->assertSet('dailyCount', $attempt);
        }

        Notification::assertSentToTimes($member, MemberVerifyEmailNotification::class, 5);

        // Send #6 on the same calendar day is blocked even after cooldown passes.
        $this->travel(61)->seconds();

        Livewire::test(VerifyEmail::class)
            ->call('resend')
            ->assertSet('feedbackType', 'error')
            ->assertSet('dailyCount', 5);

        Notification::assertSentToTimes($member, MemberVerifyEmailNotification::class, 5);

        // Next calendar day resets the daily quota.
        $this->travelTo(now()->addDay()->startOfDay()->addMinute());

        Livewire::test(VerifyEmail::class)
            ->call('resend')
            ->assertSet('feedbackType', 'success')
            ->assertSet('dailyCount', 1);

        Notification::assertSentToTimes($member, MemberVerifyEmailNotification::class, 6);
    }

    public function test_social_member_without_email_can_access_dashboard(): void
    {
        $member = Member::factory()->socialOnly('instagram')->create([
            'email' => null,
            'email_verified_at' => null,
        ]);

        $this->actingAs($member, 'member')
            ->get(route('member.dashboard'))
            ->assertOk();
    }
}
