<div>
    @if ($mode === 'login')
        <x-auth-card
            badge="Portal Berita & Artikel"
            title="Masuk Panel Admin"
            subtitle="Masuk menggunakan akun Super Admin, Admin, atau Creator untuk mengelola berita dan artikel."
        >
            @if ($statusMessage !== '')
                <div class="mb-4">
                    <x-alert type="success" :message="$statusMessage" />
                </div>
            @endif

            @if ($errorMessage !== '')
                <div class="mb-4">
                    <x-alert type="error" :message="$errorMessage" />
                </div>
            @endif

            <form wire:submit="authenticate" class="flex flex-col gap-4" novalidate>
                <x-input
                    label="Email"
                    name="email"
                    type="email"
                    wire:model="email"
                    placeholder="admin@domain.com"
                    autocomplete="email"
                    required
                />

                <x-input
                    label="Password"
                    name="password"
                    type="password"
                    wire:model="password"
                    placeholder="Masukkan password"
                    autocomplete="current-password"
                    required
                />

                <div class="flex items-center justify-between gap-2 text-sm">
                    <label class="inline-flex items-center gap-2 text-slate-600 dark:text-slate-400 cursor-pointer">
                        <input
                            type="checkbox"
                            wire:model="remember"
                            class="rounded border-slate-300 dark:border-slate-700"
                        >
                        <span>Ingat saya</span>
                    </label>

                    <x-button
                        type="button"
                        variant="ghost"
                        wire:click="switchMode('forgot')"
                    >
                        Lupa password?
                    </x-button>
                </div>

                @if ($recaptchaEnabled)
                    <x-recaptcha
                        wire:key="recaptcha-login"
                        :enabled="$recaptchaEnabled"
                        :site-key="$recaptchaSiteKey"
                    />
                @endif

                <div class="pt-1">
                    <x-button
                        type="submit"
                        variant="primary"
                        loading-target="authenticate"
                        class="w-full"
                    >
                        Masuk ke Panel Admin
                    </x-button>
                </div>
            </form>

            <x-slot:footer>
                Akses khusus untuk <strong>Super Admin</strong>, <strong>Admin</strong>, dan <strong>Creator</strong>. Pendaftaran akun publik tidak tersedia.
            </x-slot:footer>
        </x-auth-card>
    @elseif ($mode === 'forgot_sent')
        <x-auth-card
            badge="Email Terkirim"
            title="Cek Email Anda"
            :subtitle="'Tautan reset password telah dikirim ke '.$email.'.'"
        >
            @if ($statusMessage !== '')
                <div class="mb-4">
                    <x-alert type="success" :message="$statusMessage" />
                </div>
            @endif

            @error('email')
                <div class="mb-4">
                    <x-alert type="error" :message="$message" />
                </div>
            @enderror

            <div class="mb-4 rounded-lg border border-slate-300/80 dark:border-slate-800 ui-subtle bg-slate-200/60 dark:bg-slate-800/60 p-4 text-xs leading-relaxed text-slate-700 dark:text-slate-300 flex flex-col gap-2">
                <p><strong>Petunjuk:</strong></p>
                <p>&bull; Silakan cek kotak masuk (<strong>Inbox</strong>) email Anda, atau periksa folder <strong>Spam / Junk</strong> apabila belum terlihat.</p>
                <p>&bull; Tautan verifikasi hanya berlaku selama <strong>{{ $expiresInMinutes }} menit</strong> dan hanya dapat digunakan satu kali.</p>
                <p>&bull; Pengiriman hari ini: <strong>{{ $dailySendCount }} / {{ $dailySendLimit }}</strong> (maksimal {{ $dailySendLimit }} kali per hari).</p>
            </div>

            @if ($dailyLimitReached)
                <x-alert
                    type="error"
                    :message="'Batas pengiriman email reset password hari ini (maksimal '.$dailySendLimit.' kali) sudah tercapai. Silakan coba lagi pada tanggal berikutnya.'"
                />
            @else
                <div
                    x-data="{
                        availableAt: @entangle('resendAvailableAt'),
                        remaining: 0,
                        timer: null,
                        update() {
                            const nowSec = Math.floor(Date.now() / 1000);
                            this.remaining = Math.max(0, Number(this.availableAt || 0) - nowSec);
                        },
                        start() {
                            this.update();
                            if (this.timer) {
                                clearInterval(this.timer);
                            }
                            this.timer = setInterval(() => this.update(), 1000);
                        }
                    }"
                    x-init="start()"
                    x-effect="availableAt; update()"
                >
                    <form wire:submit="resendResetLink" class="flex flex-col gap-3" novalidate>
                        @if ($recaptchaEnabled)
                            <div x-show="remaining === 0" x-cloak>
                                <x-recaptcha
                                    wire:key="recaptcha-resend"
                                    :enabled="$recaptchaEnabled"
                                    :site-key="$recaptchaSiteKey"
                                />
                            </div>
                        @endif

                        <x-button
                            type="submit"
                            variant="primary"
                            loading-target="resendResetLink"
                            x-bind:disabled="remaining > 0"
                            class="w-full"
                        >
                            <span x-show="remaining > 0" x-cloak>
                                Kirim Ulang Email (<span x-text="remaining"></span> detik)
                            </span>
                            <span x-show="remaining === 0">
                                Kirim Ulang Email Reset Password
                            </span>
                        </x-button>
                    </form>
                </div>
            @endif

            <div class="mt-4 flex flex-col gap-2">
                <x-button
                    type="button"
                    variant="secondary"
                    wire:click="switchMode('forgot')"
                    class="w-full"
                >
                    Kembali ke Form Lupa Password
                </x-button>

                <div class="text-center pt-1">
                    <x-button
                        type="button"
                        variant="ghost"
                        wire:click="switchMode('login')"
                    >
                        Kembali ke Halaman Login
                    </x-button>
                </div>
            </div>

            <x-slot:footer>
                Pastikan alamat email yang Anda masukkan sudah terdaftar pada akun admin atau creator.
            </x-slot:footer>
        </x-auth-card>
    @else
        <x-auth-card
            badge="Pemulihan Akun"
            title="Lupa Password"
            subtitle="Masukkan email akun Anda untuk menerima tautan pengaturan ulang password."
        >
            @if ($statusMessage !== '')
                <div class="mb-4">
                    <x-alert type="success" :message="$statusMessage" />
                </div>
            @endif

            @if ($errorMessage !== '')
                <div class="mb-4">
                    <x-alert type="error" :message="$errorMessage" />
                </div>
            @endif

            <form wire:submit="sendResetLink" class="flex flex-col gap-4" novalidate>
                <x-input
                    label="Email Akun"
                    name="email"
                    type="email"
                    wire:model="email"
                    placeholder="admin@domain.com"
                    autocomplete="email"
                    required
                />

                @if ($recaptchaEnabled)
                    <x-recaptcha
                        wire:key="recaptcha-forgot"
                        :enabled="$recaptchaEnabled"
                        :site-key="$recaptchaSiteKey"
                    />
                @endif

                <div class="flex flex-col gap-2 pt-1">
                    <x-button
                        type="submit"
                        variant="primary"
                        loading-target="sendResetLink"
                        class="w-full"
                    >
                        Kirim Tautan Reset Password
                    </x-button>

                    <x-button
                        type="button"
                        variant="secondary"
                        wire:click="switchMode('login')"
                        class="w-full"
                    >
                        Kembali ke Form Login
                    </x-button>
                </div>
            </form>

            <x-slot:footer>
                Jika Anda belum memiliki akun editorial, silakan hubungi <strong>Super Admin</strong>.
            </x-slot:footer>
        </x-auth-card>
    @endif
</div>
