<x-auth-card
    badge="Verifikasi Diperlukan"
    title="Cek Email Anda"
    subtitle="Kami telah mengirim tautan verifikasi untuk mengaktifkan akun member Anda."
>
    <div class="space-y-4">
        @if (session('status'))
            <x-alert variant="success">{{ session('status') }}</x-alert>
        @endif

        @if (session('error'))
            <x-alert variant="error">{{ session('error') }}</x-alert>
        @endif

        @if ($feedbackMessage !== '')
            <x-alert :variant="$feedbackType">{{ $feedbackMessage }}</x-alert>
        @endif

        <div class="rounded-xl border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5]/70 dark:bg-slate-800/70 p-4 text-sm text-slate-700 dark:text-slate-200 leading-relaxed">
            Klik tautan verifikasi yang kami kirim ke
            <span class="font-semibold text-slate-900 dark:text-slate-100 break-all">{{ $member->email }}</span>.
            Setelah email terverifikasi, akun member Anda otomatis aktif penuh.
        </div>

        <div class="flex items-center justify-between rounded-lg border border-slate-300/80 dark:border-slate-700 bg-white/70 dark:bg-slate-800/60 px-3.5 py-2.5 text-xs text-slate-600 dark:text-slate-300">
            <span>Kuota pengiriman hari ini</span>
            <span class="font-semibold {{ $hasReachedDailyLimit ? 'text-red-600 dark:text-red-400' : 'text-slate-900 dark:text-slate-100' }}">
                {{ $dailyCount }} / {{ $dailyLimit }}
            </span>
        </div>

        <div
            x-data="{
                cooldownUntil: {{ $cooldownUntil }},
                remaining: {{ $remainingCooldown }},
                timer: null,
                init() {
                    this.tick();
                    this.timer = setInterval(() => this.tick(), 1000);
                },
                sync(until) {
                    this.cooldownUntil = Number(until) || 0;
                    this.tick();
                },
                tick() {
                    if (!this.cooldownUntil) {
                        this.remaining = 0;
                        return;
                    }
                    const nowSec = Math.floor(Date.now() / 1000);
                    this.remaining = Math.max(0, this.cooldownUntil - nowSec);
                },
                destroy() {
                    if (this.timer) clearInterval(this.timer);
                }
            }"
            x-effect="sync($wire.cooldownUntil)"
            class="space-y-2.5"
        >
            <x-button
                type="button"
                class="w-full"
                wire:click="resend"
                loadingTarget="resend"
                x-bind:disabled="remaining > 0 || {{ $hasReachedDailyLimit ? 'true' : 'false' }}"
            >
                <span wire:loading.remove wire:target="resend" class="inline-flex items-center justify-center gap-2 whitespace-nowrap">
                    @if ($hasReachedDailyLimit)
                        Batas Harian Tercapai ({{ $dailyLimit }}/{{ $dailyLimit }})
                    @else
                        <span x-show="remaining === 0">Kirim Ulang Email Verifikasi</span>
                        <span x-show="remaining > 0" x-cloak x-text="'Kirim Ulang dalam ' + remaining + ' detik'"></span>
                    @endif
                </span>
                <span wire:loading wire:target="resend" class="inline-flex items-center justify-center gap-2 whitespace-nowrap">
                    Mengirim email...
                </span>
            </x-button>

            <p class="text-center text-xs text-slate-500 dark:text-slate-400">
                Kirim ulang tersedia setiap 1 menit (maksimal {{ $dailyLimit }} email per hari).
            </p>
        </div>

        <div class="pt-2 border-t border-slate-300/80 dark:border-slate-700 flex items-center justify-between gap-3">
            <a
                href="{{ route('home') }}"
                class="text-xs font-medium text-slate-600 dark:text-slate-400 hover:underline"
            >
                ← Beranda
            </a>

            <button
                type="button"
                wire:click="logout"
                class="text-xs font-semibold text-red-600 dark:text-red-400 hover:underline"
            >
                Keluar / Ganti Akun
            </button>
        </div>
    </div>
</x-auth-card>
