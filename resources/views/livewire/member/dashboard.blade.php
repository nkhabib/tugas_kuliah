<x-auth-card
    badge="Akun Member Aktif"
    :title="$member->name"
    :subtitle="$member->email ?: 'Terhubung melalui akun sosial tanpa email'"
>
    <div class="space-y-5">
        <div class="flex items-center gap-3 rounded-xl border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5]/70 dark:bg-slate-800/70 p-3.5">
            @if ($member->avatar_url)
                <img
                    src="{{ $member->avatar_url }}"
                    alt="{{ $member->name }}"
                    class="h-12 w-12 rounded-full object-cover border border-slate-300 dark:border-slate-600 shrink-0"
                    referrerpolicy="no-referrer"
                >
            @else
                <span class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-indigo-600 dark:bg-indigo-500 text-sm font-bold text-slate-50">
                    {{ strtoupper(substr($member->name, 0, 2)) }}
                </span>
            @endif

            <div class="min-w-0">
                <p class="text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">
                    {{ $member->name }}
                </p>
                <p class="text-xs text-slate-500 dark:text-slate-400 truncate">
                    ID Subjek: <span class="font-mono">{{ $profilePayload['sub'] }}</span>
                </p>
                <div class="mt-1">
                    <x-badge variant="accent">
                        {{ strtoupper($member->sso_provider ?: 'passport') }}
                    </x-badge>
                </div>
            </div>
        </div>

        <div class="space-y-2">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                Akun Sosial Terhubung
            </h2>

            <div class="grid grid-cols-1 gap-2">
                @foreach ($providers as $provider)
                    @php
                        $linked = $linkedProviders->get($provider->value);
                    @endphp
                    <div class="flex items-center justify-between gap-3 rounded-lg border border-slate-300/80 dark:border-slate-700 bg-white/70 dark:bg-slate-800/60 px-3 py-2">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-slate-800 dark:text-slate-100">
                                {{ $provider->label() }}
                            </p>
                            @if ($linked && $linked->provider_email)
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                    {{ $linked->provider_email }}
                                </p>
                            @endif
                        </div>

                        @if ($linked)
                            <x-badge variant="success">Terhubung</x-badge>
                        @else
                            <a
                                href="{{ route('member.social.redirect', ['provider' => $provider->value]) }}"
                                class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline shrink-0"
                            >
                                Hubungkan
                            </a>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex flex-col gap-2.5 pt-1">
            <a
                href="{{ route('home') }}"
                class="ui-btn-secondary inline-flex w-full items-center justify-center rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-200/80 dark:bg-slate-800 px-4 py-2.5 text-sm font-medium text-slate-800 dark:text-slate-100 hover:bg-slate-300/70 dark:hover:bg-slate-700 transition"
            >
                Kembali ke Beranda
            </a>

            <x-button
                type="button"
                variant="danger"
                class="w-full"
                wire:click="logout"
                loadingTarget="logout"
            >
                <span wire:loading.remove wire:target="logout" class="inline-flex items-center justify-center gap-2 whitespace-nowrap">
                    Keluar dari Akun
                </span>
                <span wire:loading wire:target="logout" class="inline-flex items-center justify-center gap-2 whitespace-nowrap">
                    Mengakhiri sesi...
                </span>
            </x-button>
        </div>
    </div>
</x-auth-card>
