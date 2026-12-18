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
