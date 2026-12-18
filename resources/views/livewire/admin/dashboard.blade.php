@php
    $permissions = $user?->getAllPermissions()?->pluck('name')->values()->all() ?? [];
@endphp

<div class="flex flex-col gap-6">
    <x-card
        :title="'Selamat datang, '.($user?->name ?? 'Admin')"
        subtitle="Template awal panel admin Portal Berita & Artikel dengan navigasi berbasis role, profil akun, dan mode tampilan Dark/Light."
    >
        <x-slot:actions>
            <x-badge variant="success">{{ $user?->roleLabel() }}</x-badge>
        </x-slot:actions>

        <div class="flex flex-wrap items-center gap-3">
            <a
                href="{{ route('admin.profile') }}"
                wire:navigate
                class="ui-btn-primary inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium bg-indigo-600 text-slate-50 dark:bg-indigo-500 dark:text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition"
            >
                <x-admin.icon name="user" class="w-4 h-4" />
                <span>Kelola Profil</span>
            </a>

            <x-button
                type="button"
                variant="secondary"
                wire:click="logout"
                loading-target="logout"
            >
                <x-admin.icon name="logout" class="w-4 h-4" />
                <span>Keluar</span>
            </x-button>
        </div>
    </x-card>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <x-stat-card
            label="Peran Aktif"
            :value="$user?->roleLabel() ?? '-'"
            hint="Diatur melalui Spatie Role & Permission"
            badge="Aktif"
        />

        <x-stat-card
            label="Jumlah Izin"
            :value="(string) count($permissions)"
            hint="Hak akses aktif untuk modul portal"
        />

        <x-stat-card
            label="Mode Tampilan"
            value="Dark / Light"
            hint="Gunakan tombol tema di kanan atas"
        />
    </div>

    <x-card title="Hak Akses Akun" subtitle="Daftar permission yang dimiliki akun Anda berdasarkan role.">
        <div class="flex flex-wrap gap-2">
            @forelse ($permissions as $permission)
                <x-badge variant="accent">{{ $permission }}</x-badge>
            @empty
                <p class="text-sm ui-muted text-slate-500 dark:text-zinc-400">Belum ada permission yang ditetapkan.</p>
            @endforelse
        </div>
    </x-card>
</div>
