<?php

namespace App\Livewire\Member\Auth;

use App\Livewire\Concerns\HandlesActionErrors;
use App\Models\Member;
use App\Services\MemberAuth\MemberAuthContract;
use App\Support\EmailVerificationLimiter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.auth')]
#[Title('Verifikasi Email Member')]
class VerifyEmail extends Component
{
    use HandlesActionErrors;

    public string $feedbackMessage = '';

    public string $feedbackType = 'info';

    public int $cooldownUntil = 0;

    public int $dailyCount = 0;

    public int $dailyLimit = EmailVerificationLimiter::DAILY_LIMIT;

    private MemberAuthContract $memberAuthService;

    public function boot(MemberAuthContract $memberAuthService): void
    {
        $this->memberAuthService = $memberAuthService;
    }

    public function mount(): void
    {
        /** @var Member $member */
        $member = Auth::guard('member')->user();

        if ($member->email === null || $member->hasVerifiedEmail()) {
            $this->redirect(route('member.dashboard'), navigate: false);

            return;
        }

        $this->syncLimiterState($member);
    }

    /**
     * Resend the signed verification email link with 1-minute cooldown and 5/day limit.
     */
    public function resend(): void
    {
        /** @var Member $member */
        $member = Auth::guard('member')->user();

        if ($member->email === null || $member->hasVerifiedEmail()) {
            $this->redirect(route('member.dashboard'), navigate: false);

            return;
        }

        $this->executeSafely(
            callback: function () use ($member): void {
                $this->memberAuthService->resendVerificationEmail($member);
                $this->syncLimiterState($member);
                $this->feedbackType = 'success';
                $this->feedbackMessage = 'Tautan verifikasi baru telah dikirim ke email Anda. Silakan periksa kotak masuk atau folder spam.';
            },
            fallbackMessage: 'Terjadi kendala saat mengirim ulang email verifikasi. Silakan coba lagi nanti.',
            onError: function (string $message) use ($member): void {
                $this->syncLimiterState($member);
                $this->feedbackType = 'error';
                $this->feedbackMessage = $message;
            },
            source: __METHOD__,
        );
    }

    public function logout(): void
    {
        $this->executeSafely(
            callback: function (): void {
                $this->memberAuthService->logout();
                $this->redirect(route('member.login'), navigate: false);
            },
            source: __METHOD__,
        );
    }

    public function render(): View
    {
        /** @var Member $member */
        $member = Auth::guard('member')->user();

        if ($member->email !== null) {
            $this->syncLimiterState($member);
        }

        return view('livewire.member.auth.verify-email', [
            'member' => $member,
            'remainingCooldown' => $member->email !== null
                ? EmailVerificationLimiter::remainingCooldownSeconds($member->email)
                : 0,
            'hasReachedDailyLimit' => $this->dailyCount >= $this->dailyLimit,
        ]);
    }

    private function syncLimiterState(Member $member): void
    {
        if ($member->email === null) {
            $this->cooldownUntil = 0;
            $this->dailyCount = 0;

            return;
        }

        $this->cooldownUntil = EmailVerificationLimiter::cooldownUntil($member->email);
        $this->dailyCount = EmailVerificationLimiter::dailyCount($member->email);
    }
}
