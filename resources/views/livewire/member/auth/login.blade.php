<x-auth-card
    badge="Akun Member"
    title="Masuk ke Akun Member"
    subtitle="Gunakan email dan password atau masuk cepat melalui akun sosial Anda."
>
    @if (session('status'))
        <x-alert variant="success" class="mb-4">{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert variant="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif

    <form wire:submit="authenticate" class="space-y-4">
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
            autocomplete="current-password"
            placeholder="Masukkan password"
            required
        />

        <div class="flex items-center justify-between gap-2 pt-1">
            <x-checkbox
                name="remember"
                label="Ingat sesi saya"
                wire:model="remember"
            />
        </div>

        <x-button
            type="submit"
            class="w-full"
            loadingTarget="authenticate"
        >
            <span wire:loading.remove wire:target="authenticate" class="inline-flex items-center justify-center gap-2 whitespace-nowrap">
                Masuk
            </span>
            <span wire:loading wire:target="authenticate" class="inline-flex items-center justify-center gap-2 whitespace-nowrap">
                Memproses...
            </span>
        </x-button>
    </form>

    <div class="mt-5">
        <x-member.social-buttons mode="login" />
    </div>

    <x-slot:footer>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span>Belum punya akun member?</span>
            <a href="{{ route('member.register') }}" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                Daftar sekarang
            </a>
        </div>
        <div class="mt-2 text-center">
            <a href="{{ route('home') }}" class="text-xs text-slate-500 dark:text-slate-400 hover:underline">
                ← Kembali ke beranda
            </a>
        </div>
    </x-slot:footer>
</x-auth-card>
