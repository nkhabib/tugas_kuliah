<div
    class="flex flex-col gap-6"
    x-data
    x-on:keydown.escape.window="if ($wire.showFormModal) { $wire.closeModal(); }"
>
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-stat-card
            label="Total User"
            :value="number_format($stats['total_count'])"
            hint="Seluruh akun terdaftar pada sistem"
            badge="Akun"
        />

        <x-stat-card
            label="Dapat Dikelola"
            :value="number_format($stats['manageable_count'])"
            hint="Akun non-Super Admin yang bisa diedit/hapus"
        />

        <x-stat-card
            label="Super Admin"
            :value="number_format($stats['protected_count'])"
            hint="Akun utama dilindungi dari perubahan"
            badge="Protected"
        />

        <x-stat-card
            label="Total Role"
            :value="number_format($stats['roles_count'])"
            hint="Peran akses yang tersedia di sistem"
        />
    </div>

    @if ($statusMessage !== '')
        <x-alert type="success" :message="$statusMessage" />
    @endif

    @if ($errorMessage !== '')
        <x-alert type="error" :message="$errorMessage" />
    @endif

    <x-card
        title="Daftar User"
        subtitle="Kelola akun editorial dan administrator. Akun Super Admin dilindungi dan tidak dapat diubah atau dihapus."
    >
        @if ($canCreate)
            <x-slot:actions>
                <x-button type="button" variant="primary" wire:click="openCreateModal">
                    <x-admin.icon name="plus" class="w-4 h-4" />
                    Tambah User
                </x-button>
            </x-slot:actions>
        @endif

        <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center">
            <div class="min-w-0 flex-1">
                <x-input
                    name="search"
                    type="search"
                    aria-label="Cari user"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari nama atau email..."
                />
            </div>

            <div class="flex flex-wrap items-center gap-2 lg:flex-nowrap">
                <div class="w-full sm:w-44">
                    <x-select
                        name="roleFilter"
                        aria-label="Filter role"
                        wire:model.live="roleFilter"
                    >
                        <option value="">Semua Role</option>
                        @foreach ($filterRoles as $filterRole)
                            <option value="{{ $filterRole->name }}">
                                {{ $this->roleOptionLabel($filterRole->name) }}
                            </option>
                        @endforeach
                    </x-select>
                </div>

                <div class="w-full sm:w-28">
                    <x-select
                        name="perPage"
                        aria-label="Jumlah baris per halaman"
                        wire:model.live="perPage"
                    >
                        <option value="10">10 / hal</option>
                        <option value="15">15 / hal</option>
                        <option value="25">25 / hal</option>
                        <option value="50">50 / hal</option>
                    </x-select>
                </div>

                @if ($hasActiveFilters)
                    <x-button
                        type="button"
                        variant="secondary"
                        class="px-3 py-2 text-xs whitespace-nowrap"
                        wire:click="resetFilters"
                    >
                        Reset
                    </x-button>
                @endif
            </div>
        </div>

        @if ($users->isEmpty())
            <div class="rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-slate-200/40 dark:bg-slate-800/40 px-6 py-12 text-center">
                <p class="text-sm font-semibold ui-text-main text-slate-800 dark:text-slate-200">
                    Tidak ada user ditemukan
                </p>
                <p class="mt-1 text-xs ui-muted text-slate-600 dark:text-slate-400">
                    @if ($hasActiveFilters)
                        Coba ubah atau reset filter pencarian Anda.
                    @else
                        Tambahkan user baru untuk mulai mengelola akses panel.
                    @endif
                </p>
            </div>
        @else
            <div class="overflow-x-auto -mx-5 sm:-mx-6">
                <table class="min-w-full divide-y divide-slate-300/80 dark:divide-slate-800 text-sm">
                    <thead class="bg-slate-200/60 dark:bg-slate-800/70">
                        <tr>
                            <x-sortable-th
                                column="name"
                                label="User"
                                :sort-by="$sortBy"
                                :sort-dir="$sortDir"
                                class="px-5"
                            />
                            <x-sortable-th
                                column="role"
                                label="Role"
                                :sort-by="$sortBy"
                                :sort-dir="$sortDir"
                            />
                            <x-sortable-th
                                column="status"
                                label="Status"
                                :sort-by="$sortBy"
                                :sort-dir="$sortDir"
                            />
                            <x-sortable-th
                                column="created_at"
                                label="Dibuat"
                                :sort-by="$sortBy"
                                :sort-dir="$sortDir"
                            />
                            <th scope="col" class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-300/60 dark:divide-slate-800">
                        @foreach ($users as $listedUser)
                            @php
                                $isProtected = $listedUser->isSuperAdmin();
                                $isSelf = $currentUser !== null && $currentUser->is($listedUser);
                                $roleLabel = $listedUser->roleLabel() ?? 'Tanpa Role';
                            @endphp
                            <tr
                                wire:key="managed-user-row-{{ $listedUser->id }}"
                                class="hover:bg-slate-200/40 dark:hover:bg-slate-800/40 transition"
                            >
                                <td class="px-5 py-3.5 align-middle">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-semibold ui-text-main text-slate-900 dark:text-slate-100">
                                            {{ $listedUser->name }}
                                        </span>
                                        @if ($isSelf)
                                            <x-badge variant="success" class="px-2 py-0.5 text-[11px]">Akun Anda</x-badge>
                                        @endif
                                    </div>
                                    <div class="text-xs ui-muted text-slate-600 dark:text-slate-400">
                                        {{ $listedUser->email }}
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-middle">
                                    <x-badge :variant="$isProtected ? 'accent' : 'neutral'">
                                        {{ $roleLabel }}
                                    </x-badge>
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-middle">
                                    @if ($isProtected)
                                        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-indigo-700 dark:text-indigo-300">
                                            <x-admin.icon name="lock" class="w-3.5 h-3.5" />
                                            Dilindungi
                                        </span>
                                    @else
                                        <x-badge variant="success">Aktif</x-badge>
                                    @endif
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-middle text-xs ui-muted text-slate-600 dark:text-slate-400">
                                    {{ $listedUser->created_at?->format('d M Y') ?? '—' }}
                                </td>

                                <td class="px-5 py-3.5 whitespace-nowrap text-right align-middle">
                                    @if ($isProtected)
                                        <span class="text-xs ui-muted text-slate-500 dark:text-slate-400">
                                            Tidak dapat diubah
                                        </span>
                                    @else
                                        <div class="inline-flex items-center justify-end gap-2">
                                            @if ($canEdit)
                                                <x-button
                                                    type="button"
                                                    variant="secondary"
                                                    class="px-3 py-1.5 text-xs"
                                                    wire:click="openEditModal({{ $listedUser->id }})"
                                                >
                                                    <x-admin.icon name="pencil" class="w-3.5 h-3.5" />
                                                    Edit
                                                </x-button>
                                            @endif

                                            @if ($canDelete && ! $isSelf)
                                                <x-button
                                                    type="button"
                                                    variant="danger"
                                                    class="px-3 py-1.5 text-xs"
                                                    data-confirm-title="Hapus User?"
                                                    :data-confirm-text="'Akun '.$listedUser->name.' ('.$listedUser->email.') akan dihapus permanen.'"
                                                    x-data
                                                    x-on:click="if (window.confirmLivewireDelete) { window.confirmLivewireDelete($wire, 'deleteUser', {{ $listedUser->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText }); } else if (window.confirm($el.dataset.confirmText)) { $wire.deleteUser({{ $listedUser->id }}); }"
                                                >
                                                    <x-admin.icon name="trash" class="w-3.5 h-3.5" />
                                                    Hapus
                                                </x-button>
                                            @endif

                                            @if (! $canEdit && (! $canDelete || $isSelf))
                                                <span class="text-xs ui-muted text-slate-500 dark:text-slate-400">—</span>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($users->hasPages())
                <div class="mt-5 border-t border-slate-300/70 dark:border-slate-800 pt-4">
                    {{ $users->links() }}
                </div>
            @endif
        @endif

        <x-slot:footer>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span wire:loading.remove>
                    Menampilkan {{ $users->count() }} dari {{ number_format($users->total()) }} user.
                </span>
                <span class="font-medium text-indigo-600 dark:text-indigo-400" wire:loading>
                    Memuat data user...
                </span>
            </div>
        </x-slot:footer>
    </x-card>

    @if ($showFormModal)
        @php
            $isEditing = $editingUserId !== null;
        @endphp

        <x-modal
            id="user-form-modal"
            :title="$isEditing ? 'Edit User' : 'Tambah User Baru'"
            :subtitle="$isEditing ? 'Perbarui data akun dan role. Kosongkan password jika tidak ingin menggantinya.' : 'Buat akun baru untuk mengakses panel admin sesuai role yang dipilih.'"
            max-width="max-w-xl"
            close-action="closeModal"
        >
            <form id="user-form" wire:submit="save" class="flex flex-col gap-4" novalidate>
                <x-input
                    label="Nama Lengkap"
                    name="name"
                    type="text"
                    wire:model="name"
                    placeholder="Contoh: Budi Santoso"
                    required
                />

                <x-input
                    label="Email"
                    name="email"
                    type="email"
                    wire:model="email"
                    placeholder="nama@domain.com"
                    required
                />

                <x-select
                    label="Role Utama"
                    name="role"
                    wire:model="role"
                    hint="Role Super Admin tidak tersedia untuk ditetapkan melalui menu ini."
                    required
                >
                    <option value="">-- Pilih Role --</option>
                    @foreach ($assignableRoles as $assignableRole)
                        <option value="{{ $assignableRole->name }}">
                            {{ $this->roleOptionLabel($assignableRole->name) }} ({{ $assignableRole->name }})
                        </option>
                    @endforeach
                </x-select>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-input
                        label="Password"
                        name="password"
                        type="password"
                        wire:model="password"
                        autocomplete="new-password"
                        :hint="$isEditing ? 'Kosongkan jika tidak ingin mengubah password.' : 'Minimal 8 karakter, kombinasi huruf dan angka.'"
                        :required="! $isEditing"
                    />

                    <x-input
                        label="Konfirmasi Password"
                        name="password_confirmation"
                        type="password"
                        wire:model="password_confirmation"
                        autocomplete="new-password"
                        :required="! $isEditing"
                    />
                </div>
            </form>

            <x-slot:footer>
                <x-button type="button" variant="secondary" wire:click="closeModal">
                    Batal
                </x-button>

                <x-button type="submit" form="user-form" variant="primary" loading-target="save">
                    {{ $isEditing ? 'Simpan Perubahan' : 'Buat User' }}
                </x-button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
