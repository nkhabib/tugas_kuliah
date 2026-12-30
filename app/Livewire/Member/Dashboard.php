<?php

namespace App\Livewire\Member;

use App\Enums\SocialProvider;
use App\Livewire\Concerns\HandlesActionErrors;
use App\Models\Member;
use App\Services\MemberAuth\MemberAuthContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.auth')]
#[Title('Akun Member')]
class Dashboard extends Component
{
    use HandlesActionErrors;

    private MemberAuthContract $memberAuthService;

    public function boot(MemberAuthContract $memberAuthService): void
    {
        $this->memberAuthService = $memberAuthService;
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
        $member->loadMissing('socialAccounts');

        $linkedProviders = $member->socialAccounts
            ->keyBy('provider');

        $visibleProviders = array_values(array_filter(
            SocialProvider::cases(),
            static fn (SocialProvider $provider): bool => $provider->isEnabled() || $linkedProviders->has($provider->value),
        ));

        return view('livewire.member.dashboard', [
            'member' => $member,
            'profilePayload' => $this->memberAuthService->formatProfilePayload($member),
            'providers' => $visibleProviders,
            'linkedProviders' => $linkedProviders,
        ]);
    }
}
