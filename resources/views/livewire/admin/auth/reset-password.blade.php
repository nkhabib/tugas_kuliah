<div>
    <x-auth-card
        badge="Reset Password"
        title="Atur Ulang Password"
        subtitle="Masukkan password baru untuk akun Super Admin, Admin, atau Creator Anda."
    >
        <form wire:submit="resetPassword" class="flex flex-col gap-4" novalidate>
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
                label="Password Baru"
                name="password"
                type="password"
                wire:model="password"
                placeholder="Minimal 8 karakter"
                autocomplete="new-password"
                required
            />

            <x-input
                label="Konfirmasi Password Baru"
                name="password_confirmation"
                type="password"
                wire:model="password_confirmation"
                placeholder="Ulangi password baru"
                autocomplete="new-password"
                required
            />

            <div class="flex flex-col gap-2 pt-1">
                <x-button
                    type="submit"
                    variant="primary"
                    loading-target="resetPassword"
                    class="w-full"
                >
                    Simpan Password Baru
                </x-button>

                <a
                    href="{{ route('admin.login') }}"
                    class="inline-flex items-center justify-center ui-btn-secondary px-4 py-2.5 rounded-lg text-sm font-medium text-center"
                >
                    Kembali ke Login
                </a>
            </div>
        </form>
    </x-auth-card>
</div>
