<x-auth-card
    badge="Pendaftaran Member"
    title="Buat Akun Member"
    subtitle="Satu akun untuk mengakses layanan website dan aplikasi mobile Anda secara aman."
>
    @if (session('error'))
        <x-alert variant="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif

    <form wire:submit="register" class="space-y-4">
        <x-input
            label="Nama Lengkap"
            name="name"
            type="text"
            wire:model="name"
            autocomplete="name"
            placeholder="Nama lengkap Anda"
            required
        />

        <x-input
            label="Email"
            name="email"
            type="email"
            wire:model="email"
            autocomplete="email"
            placeholder="nama@contoh.com"
            required
        />

        <x-input
            label="Password"
            name="password"
            type="password"
            wire:model="password"
            autocomplete="new-password"
            placeholder="Minimal 8 karakter (huruf & angka)"
            required
        />

        <x-input
            label="Konfirmasi Password"
            name="password_confirmation"
            type="password"
            wire:model="password_confirmation"
            autocomplete="new-password"
            placeholder="Ulangi password"
            required
        />

        <x-button
            type="submit"
            class="w-full"
            loadingTarget="register"
        >
            <span wire:loading.remove wire:target="register" class="inline-flex items-center justify-center gap-2 whitespace-nowrap">
                Daftar Akun
            </span>
            <span wire:loading wire:target="register" class="inline-flex items-center justify-center gap-2 whitespace-nowrap">
                Mendaftarkan...
            </span>
        </x-button>
    </form>

    <div class="mt-5">
        <x-member.social-buttons mode="register" />
    </div>

    <x-slot:footer>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span>Sudah punya akun member?</span>
            <a href="{{ route('member.login') }}" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                Masuk di sini
            </a>
        </div>
        <div class="mt-2 text-center">
            <a href="{{ route('home') }}" class="text-xs text-slate-500 dark:text-slate-400 hover:underline">
                ← Kembali ke beranda
            </a>
        </div>
    </x-slot:footer>
</x-auth-card>
