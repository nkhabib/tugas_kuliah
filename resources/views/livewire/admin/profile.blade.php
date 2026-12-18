<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="flex flex-col gap-6">
        <x-card title="Ringkasan Akun" subtitle="Informasi peran dan izin akses Anda saat ini.">
            <div class="flex flex-col gap-3">
                <div>
                    <p class="text-xs ui-muted text-slate-500 dark:text-zinc-400">Nama</p>
                    <p class="text-sm font-semibold text-slate-900 dark:text-zinc-100">{{ $user?->name }}</p>
                </div>
                <div>
                    <p class="text-xs ui-muted text-slate-500 dark:text-zinc-400">Email</p>
                    <p class="text-sm text-slate-700 dark:text-zinc-300">{{ $user?->email }}</p>
                </div>
                <div>
                    <p class="text-xs mb-1.5 ui-muted text-slate-500 dark:text-zinc-400">Role</p>
                    <x-badge variant="success">{{ $user?->roleLabel() }}</x-badge>
                </div>
                <div>
                    <p class="text-xs mb-1.5 ui-muted text-slate-500 dark:text-zinc-400">Izin Akses</p>
                    <div class="flex flex-wrap gap-1.5">
                        @forelse ($user?->getAllPermissions() ?? [] as $permission)
                            <x-badge variant="neutral">{{ $permission->name }}</x-badge>
                        @empty
                            <span class="text-xs ui-muted text-slate-500 dark:text-zinc-400">Tidak ada izin khusus</span>
                        @endforelse
                    </div>
                </div>
            </div>
        </x-card>
    </div>

    <div class="lg:col-span-2 flex flex-col gap-6">
        <x-card title="Informasi Profil" subtitle="Perbarui nama tampilan dan alamat email akun Anda.">
            @if ($profileStatus !== '')
                <div class="mb-4">
                    <x-alert type="success" :message="$profileStatus" />
                </div>
            @endif

            <form wire:submit="updateProfile" class="flex flex-col gap-4" novalidate>
                <x-input
                    label="Nama Lengkap"
                    name="name"
                    type="text"
                    wire:model="name"
                    autocomplete="name"
                    required
                />

                <x-input
                    label="Alamat Email"
                    name="email"
                    type="email"
                    wire:model="email"
                    autocomplete="email"
                    required
                />

                <div>
                    <x-button type="submit" variant="primary" loading-target="updateProfile">
                        Simpan Profil
                    </x-button>
                </div>
            </form>
        </x-card>

        <x-card title="Ubah Password" subtitle="Gunakan password yang kuat untuk menjaga keamanan akun editorial.">
            @if ($passwordStatus !== '')
                <div class="mb-4">
                    <x-alert type="success" :message="$passwordStatus" />
                </div>
            @endif

            <form wire:submit="updatePassword" class="flex flex-col gap-4" novalidate>
                <x-input
                    label="Password Saat Ini"
                    name="current_password"
                    type="password"
                    wire:model="current_password"
                    autocomplete="current-password"
                    required
                />

                <x-input
                    label="Password Baru"
                    name="password"
                    type="password"
                    wire:model="password"
                    autocomplete="new-password"
                    required
                />

                <x-input
                    label="Konfirmasi Password Baru"
                    name="password_confirmation"
                    type="password"
                    wire:model="password_confirmation"
                    autocomplete="new-password"
                    required
                />

                <div>
                    <x-button type="submit" variant="primary" loading-target="updatePassword">
                        Perbarui Password
                    </x-button>
                </div>
            </form>
        </x-card>
    </div>
</div>
