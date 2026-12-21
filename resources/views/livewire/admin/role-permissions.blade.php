<div class="flex flex-col gap-6">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <x-stat-card
            label="Total Role"
            :value="(string) $stats['roles_count']"
            hint="Peran akses yang terdaftar pada sistem"
            badge="RBAC"
        />

        <x-stat-card
            label="Total Izin"
            :value="(string) $stats['permissions_count']"
            hint="Granular permission untuk fitur & konten"
        />

        <x-stat-card
            label="Total User"
            :value="(string) $stats['users_count']"
            hint="Akun editorial dan administrator"
        />
    </div>

    @if ($statusMessage !== '')
        <x-alert type="success" :message="$statusMessage" />
    @endif

    @if ($errorMessage !== '')
        <x-alert type="error" :message="$errorMessage" />
    @endif

    <div class="flex flex-wrap items-center gap-2">
        <x-button
            type="button"
            :variant="$activeTab === 'roles' ? 'primary' : 'secondary'"
            wire:click="switchTab('roles')"
        >
            Role & Matriks Izin
        </x-button>

        <x-button
            type="button"
            :variant="$activeTab === 'users' ? 'primary' : 'secondary'"
            wire:click="switchTab('users')"
        >
            Hak Akses User
        </x-button>
    </div>

    @if ($activeTab === 'roles')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="flex flex-col gap-6">
                <x-card title="Daftar Role" subtitle="Pilih role untuk mengatur izin aksesnya.">
                    <div class="flex flex-col gap-2">
                        @foreach ($roles as $role)
                            @php
                                $isSelected = $selectedRole && $selectedRole->id === $role->id;
                                $isCoreRole = in_array($role->name, $coreRoles, true);
                                $roleLabel = \App\Enums\UserRole::tryFrom($role->name)?->label()
                                    ?? \Illuminate\Support\Str::headline($role->name);
                            @endphp
                            <div
                                wire:key="role-item-{{ $role->id }}"
                                class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2.5 transition {{ $isSelected ? 'ui-list-item-active border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/50' : 'ui-list-item border-slate-300/80 dark:border-slate-700 bg-slate-200/40 dark:bg-slate-800/60' }}"
                            >
                                <button
                                    type="button"
                                    wire:click="selectRole({{ $role->id }})"
                                    class="ui-text-main min-w-0 flex-1 text-left text-slate-900 dark:text-slate-100 cursor-pointer"
                                >
                                    <span class="ui-text-main block text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">
                                        {{ $roleLabel }}
                                    </span>
                                    <span class="block text-xs ui-muted text-slate-600 dark:text-slate-400">
                                        {{ $role->name }} &bull; {{ $role->permissions->count() }} izin &bull; {{ $role->users_count }} user
                                    </span>
                                </button>

                                @if ($isCoreRole)
                                    <x-badge variant="accent">Bawaan</x-badge>
                                @else
                                    <x-button
                                        type="button"
                                        variant="danger"
                                        class="px-2.5 py-1 text-xs"
                                        data-confirm-title="Hapus Role?"
                                        :data-confirm-text="'Role '.$role->name.' akan dihapus permanen.'"
                                        x-data
                                        x-on:click="if (window.confirmLivewireDelete) { window.confirmLivewireDelete($wire, 'deleteRole', {{ $role->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText }); } else if (window.confirm($el.dataset.confirmText)) { $wire.deleteRole({{ $role->id }}); }"
                                    >
                                        Hapus
                                    </x-button>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    <form wire:submit="createRole" class="mt-4 pt-4 border-t border-slate-300/80 dark:border-slate-800 flex flex-col gap-3" novalidate>
                        <x-input
                            label="Tambah Role Baru"
                            name="newRoleName"
                            type="text"
                            wire:model="newRoleName"
                            placeholder="contoh: editor"
                            hint="Huruf kecil, angka, tanda hubung (-), atau garis bawah (_)."
                            required
                        />

                        <div>
                            <x-button type="submit" variant="secondary" loading-target="createRole">
                                Tambah Role
                            </x-button>
                        </div>
                    </form>
                </x-card>

                <x-card title="Daftar Izin (Permissions)" subtitle="Daftar seluruh izin akses yang terdaftar pada sistem.">
                    <div class="flex flex-col gap-2">
                        @forelse ($permissions as $permission)
                            @php
                                $isCorePermission = in_array($permission->name, $corePermissions, true);
                            @endphp
                            <div
                                wire:key="permission-item-{{ $permission->id }}"
                                class="ui-list-item flex items-center justify-between gap-2 rounded-lg border border-slate-300/80 dark:border-slate-700 bg-slate-200/40 dark:bg-slate-800/60 px-3 py-2"
                            >
                                <div class="min-w-0">
                                    <p class="ui-text-main text-xs font-semibold text-slate-900 dark:text-slate-100 truncate">
                                        {{ $permission->name }}
                                    </p>
                                    <p class="text-[11px] ui-muted text-slate-600 dark:text-slate-400">
                                        Dipakai {{ $permission->roles_count }} role
                                    </p>
                                </div>

                                <x-badge :variant="$isCorePermission ? 'neutral' : 'accent'">
                                    {{ $isCorePermission ? 'Inti' : 'Terdaftar' }}
                                </x-badge>
                            </div>
                        @empty
                            <p class="text-sm ui-muted text-slate-500 dark:text-slate-400">
                                Belum ada izin yang terdaftar.
                            </p>
                        @endforelse
                    </div>
                </x-card>
            </div>

            <div class="lg:col-span-2">
                @if ($selectedRole)
                    @php
                        $selectedRoleLabel = \App\Enums\UserRole::tryFrom($selectedRole->name)?->label()
                            ?? \Illuminate\Support\Str::headline($selectedRole->name);
                    @endphp
                    <x-card
                        :title="'Izin untuk Role: '.$selectedRoleLabel"
                        subtitle="Centang izin yang diberikan kepada role ini, lalu simpan perubahan."
                    >
                        <x-slot:actions>
                            <x-badge variant="accent">{{ $selectedRole->name }}</x-badge>
                        </x-slot:actions>

                        @if ($selectedRole->name === \App\Enums\UserRole::SuperAdmin->value)
                            <div class="mb-4">
                                <x-alert
                                    type="info"
                                    message="Super Admin memiliki akses penuh ke seluruh sistem melalui kebijakan otorisasi utama, namun daftar centang tetap dapat disesuaikan untuk konsistensi audit."
                                />
                            </div>
                        @endif

                        <form wire:submit="saveRolePermissions" class="flex flex-col gap-5">
                            @if ($permissions->isEmpty())
                                <p class="text-sm ui-muted text-slate-500 dark:text-slate-400">
                                    Belum ada izin yang tersedia.
                                </p>
                            @else
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-xs ui-muted text-slate-600 dark:text-slate-400">
                                        Atur pilihan izin sekaligus atau satu per satu:
                                    </p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-button
                                            type="button"
                                            variant="secondary"
                                            class="px-3 py-1.5 text-xs"
                                            wire:click="selectAllRolePermissions"
                                            loading-target="selectAllRolePermissions"
                                        >
                                            Pilih Semua
                                        </x-button>
                                        <x-button
                                            type="button"
                                            variant="secondary"
                                            class="px-3 py-1.5 text-xs"
                                            wire:click="clearRolePermissions"
                                            loading-target="clearRolePermissions"
                                        >
                                            Kosongkan Semua
                                        </x-button>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    @foreach ($permissions as $permission)
                                        <x-checkbox
                                            wire:key="matrix-perm-{{ $selectedRole->id }}-{{ $permission->id }}"
                                            wire:model="rolePermissions"
                                            :value="$permission->name"
                                            :label="$permission->name"
                                            :description="'Guard: '.$permission->guard_name"
                                        />
                                    @endforeach
                                </div>
                            @endif

                            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-300/80 dark:border-slate-800">
                                <p class="text-xs ui-muted text-slate-600 dark:text-slate-400">
                                    Terpilih: {{ count($rolePermissions) }} dari {{ $permissions->count() }} izin.
                                </p>

                                <x-button type="submit" variant="primary" loading-target="saveRolePermissions">
                                    Simpan Izin Role
                                </x-button>
                            </div>
                        </form>
                    </x-card>
                @else
                    <x-card title="Izin Role" subtitle="Pilih salah satu role di sebelah kiri untuk mulai mengatur izin." />
                @endif
            </div>
        </div>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="flex flex-col gap-4">
                <x-card title="Daftar User" subtitle="Cari dan pilih akun untuk mengubah role atau izin langsungnya.">
                    <div class="mb-4">
                        <x-input
                            label="Cari User"
                            name="userSearch"
                            type="text"
                            wire:model.live.debounce.300ms="userSearch"
                            placeholder="Cari nama atau email..."
                        />
                    </div>

                    <div class="flex flex-col gap-2">
                        @forelse ($users as $listedUser)
                            @php
                                $isUserSelected = $selectedUser && $selectedUser->id === $listedUser->id;
                            @endphp
                            <button
                                type="button"
                                wire:key="user-item-{{ $listedUser->id }}"
                                wire:click="selectUser({{ $listedUser->id }})"
                                class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2.5 text-left transition cursor-pointer {{ $isUserSelected ? 'ui-list-item-active border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/50' : 'ui-list-item border-slate-300/80 dark:border-slate-700 bg-slate-200/40 dark:bg-slate-800/60' }}"
                            >
                                <span class="min-w-0 flex-1">
                                    <span class="ui-text-main block text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">
                                        {{ $listedUser->name }}
                                    </span>
                                    <span class="block text-xs ui-muted text-slate-600 dark:text-slate-400 truncate">
                                        {{ $listedUser->email }}
                                    </span>
                                </span>

                                <x-badge variant="neutral">{{ $listedUser->roleLabel() }}</x-badge>
                            </button>
                        @empty
                            <p class="text-sm ui-muted text-slate-500 dark:text-slate-400">
                                Tidak ada user yang cocok dengan pencarian.
                            </p>
                        @endforelse
                    </div>
                </x-card>
            </div>

            <div class="lg:col-span-2">
                @if ($selectedUser)
                    <x-card
                        :title="'Atur Hak Akses: '.$selectedUser->name"
                        :subtitle="$selectedUser->email"
                    >
                        <x-slot:actions>
                            <x-badge variant="success">{{ $selectedUser->roleLabel() }}</x-badge>
                        </x-slot:actions>

                        <form wire:submit="saveUserAccess" class="flex flex-col gap-5">
                            <x-select
                                label="Role Utama"
                                name="selectedUserRole"
                                wire:model="selectedUserRole"
                                hint="Menentukan peran utama user pada panel editorial."
                                required
                            >
                                <option value="">-- Pilih Role --</option>
                                @foreach ($roles as $role)
                                    @php
                                        $optionLabel = \App\Enums\UserRole::tryFrom($role->name)?->label()
                                            ?? \Illuminate\Support\Str::headline($role->name);
                                    @endphp
                                    <option value="{{ $role->name }}">{{ $optionLabel }} ({{ $role->name }})</option>
                                @endforeach
                            </x-select>

                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                    <div>
                                        <p class="ui-text-main text-sm font-medium text-slate-800 dark:text-slate-100">
                                            Izin Tambahan Langsung (Opsional)
                                        </p>
                                        <p class="mt-0.5 text-xs ui-muted text-slate-600 dark:text-slate-400">
                                            Izin ini ditambahkan langsung ke user di luar izin bawaan role-nya.
                                        </p>
                                    </div>

                                    @if ($permissions->isNotEmpty())
                                        <div class="flex flex-wrap items-center gap-2">
                                            <x-button
                                                type="button"
                                                variant="secondary"
                                                class="px-3 py-1.5 text-xs"
                                                wire:click="selectAllUserPermissions"
                                                loading-target="selectAllUserPermissions"
                                            >
                                                Pilih Semua
                                            </x-button>
                                            <x-button
                                                type="button"
                                                variant="secondary"
                                                class="px-3 py-1.5 text-xs"
                                                wire:click="clearUserPermissions"
                                                loading-target="clearUserPermissions"
                                            >
                                                Kosongkan Semua
                                            </x-button>
                                        </div>
                                    @endif
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    @foreach ($permissions as $permission)
                                        <x-checkbox
                                            wire:key="user-perm-{{ $selectedUser->id }}-{{ $permission->id }}"
                                            wire:model="userDirectPermissions"
                                            :value="$permission->name"
                                            :label="$permission->name"
                                            :description="'Direct permission'"
                                        />
                                    @endforeach
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-300/80 dark:border-slate-800">
                                <div class="flex flex-wrap gap-1.5">
                                    <span class="text-xs ui-muted text-slate-600 dark:text-slate-400">Izin efektif saat ini:</span>
                                    <span class="ui-text-main text-xs font-semibold text-slate-800 dark:text-slate-100">
                                        {{ $selectedUser->getAllPermissions()->count() }} izin
                                    </span>
                                </div>

                                <x-button type="submit" variant="primary" loading-target="saveUserAccess">
                                    Simpan Hak Akses User
                                </x-button>
                            </div>
                        </form>
                    </x-card>
                @else
                    <x-card title="Hak Akses User" subtitle="Pilih salah satu user di sebelah kiri untuk mengatur role dan izinnya." />
                @endif
            </div>
        </div>
    @endif
</div>
