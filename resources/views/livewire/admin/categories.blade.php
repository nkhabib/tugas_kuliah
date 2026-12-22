<div
    class="flex flex-col gap-6"
    x-data
    x-on:keydown.escape.window="if ($wire.showFormModal) { $wire.closeModal(); }"
>
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-stat-card
            label="Total Kategori"
            :value="number_format($stats['total_count'])"
            hint="Seluruh kategori artikel yang tersedia"
            badge="Editorial"
        />

        <x-stat-card
            label="Kategori Aktif"
            :value="number_format($stats['active_count'])"
            hint="Siap digunakan saat menyusun artikel"
        />

        <x-stat-card
            label="Kategori Nonaktif"
            :value="number_format($stats['inactive_count'])"
            hint="Disembunyikan dari pilihan aktif"
        />

        <x-stat-card
            label="Ditambahkan 30 Hari"
            :value="number_format($stats['recent_count'])"
            hint="Kategori baru dalam 30 hari terakhir"
        />
    </div>

    @if ($statusMessage !== '')
        <x-alert type="success" :message="$statusMessage" />
    @endif

    @if ($errorMessage !== '')
        <x-alert type="error" :message="$errorMessage" />
    @endif

    <x-card
        title="Daftar Kategori Artikel"
        subtitle="Atur pengelompokan berita dan artikel portal beserta slug URL dan status keaktifannya."
    >
        @if ($canCreate)
            <x-slot:actions>
                <x-button type="button" variant="primary" wire:click="openCreateModal">
                    <x-admin.icon name="plus" class="w-4 h-4" />
                    Tambah Kategori
                </x-button>
            </x-slot:actions>
        @endif

        <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center">
            <div class="min-w-0 flex-1">
                <x-input
                    name="search"
                    type="search"
                    aria-label="Cari kategori"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari nama, slug, atau deskripsi..."
                />
            </div>

            <div class="flex flex-wrap items-center gap-2 lg:flex-nowrap">
                <div class="w-full sm:w-44">
                    <x-select
                        name="statusFilter"
                        aria-label="Filter status"
                        wire:model.live="statusFilter"
                    >
                        <option value="">Semua Status</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Nonaktif</option>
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

        @if ($categories->isEmpty())
            <div class="rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-slate-200/40 dark:bg-slate-800/40 px-6 py-12 text-center">
                <p class="text-sm font-semibold ui-text-main text-slate-800 dark:text-slate-200">
                    Tidak ada kategori ditemukan
                </p>
                <p class="mt-1 text-xs ui-muted text-slate-600 dark:text-slate-400">
                    @if ($hasActiveFilters)
                        Coba ubah atau reset filter pencarian Anda.
                    @else
                        Tambahkan kategori pertama untuk mulai mengelompokkan artikel.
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
                                label="Kategori"
                                :sort-by="$sortBy"
                                :sort-dir="$sortDir"
                                class="px-5"
                            />
                            <x-sortable-th
                                column="slug"
                                label="Slug"
                                :sort-by="$sortBy"
                                :sort-dir="$sortDir"
                            />
                            <x-sortable-th
                                column="is_active"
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
                        @foreach ($categories as $category)
                            <tr
                                wire:key="category-row-{{ $category->id }}"
                                class="hover:bg-slate-200/40 dark:hover:bg-slate-800/40 transition"
                            >
                                <td class="px-5 py-3.5 align-middle max-w-md">
                                    <div class="text-sm font-semibold ui-text-main text-slate-900 dark:text-slate-100">
                                        {{ $category->name }}
                                    </div>
                                    @if ($category->description)
                                        <p class="mt-0.5 text-xs ui-muted text-slate-600 dark:text-slate-400 line-clamp-2">
                                            {{ $category->description }}
                                        </p>
                                    @else
                                        <p class="mt-0.5 text-xs italic ui-muted text-slate-500 dark:text-slate-500">
                                            Tanpa deskripsi
                                        </p>
                                    @endif
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-middle">
                                    <code class="rounded bg-slate-200/80 dark:bg-slate-800 px-2 py-0.5 text-xs font-mono text-slate-700 dark:text-slate-300">
                                        {{ $category->slug }}
                                    </code>
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-middle">
                                    <x-badge :variant="$category->is_active ? 'success' : 'neutral'">
                                        {{ $category->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </x-badge>
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-middle text-xs ui-muted text-slate-600 dark:text-slate-400">
                                    {{ $category->created_at?->format('d M Y') ?? '—' }}
                                </td>

                                <td class="px-5 py-3.5 whitespace-nowrap text-right align-middle">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        @if ($canEdit)
                                            @if ($category->is_active)
                                                <x-action-button
                                                    icon="ban"
                                                    variant="deactivate"
                                                    label="Nonaktifkan kategori"
                                                    wire:key="category-deactivate-{{ $category->id }}"
                                                    data-confirm-title="Nonaktifkan Kategori?"
                                                    :data-confirm-text="'Kategori '.$category->name.' akan dinonaktifkan dan disembunyikan dari pilihan aktif.'"
                                                    data-confirm-button="Ya, Nonaktifkan"
                                                    x-on:click="if (window.confirmLivewireAction) { window.confirmLivewireAction($wire, 'toggleStatus', {{ $category->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'warning', confirmText: $el.dataset.confirmButton, confirmColor: '#d97706' }); } else if (window.confirm($el.dataset.confirmText)) { $wire.toggleStatus({{ $category->id }}); }"
                                                    wire:loading.attr="disabled"
                                                    wire:target="toggleStatus({{ $category->id }})"
                                                />
                                            @else
                                                <x-action-button
                                                    icon="check"
                                                    variant="activate"
                                                    label="Aktifkan kategori"
                                                    wire:key="category-activate-{{ $category->id }}"
                                                    data-confirm-title="Aktifkan Kategori?"
                                                    :data-confirm-text="'Kategori '.$category->name.' akan diaktifkan dan siap digunakan kembali.'"
                                                    data-confirm-button="Ya, Aktifkan"
                                                    x-on:click="if (window.confirmLivewireAction) { window.confirmLivewireAction($wire, 'toggleStatus', {{ $category->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#059669' }); } else if (window.confirm($el.dataset.confirmText)) { $wire.toggleStatus({{ $category->id }}); }"
                                                    wire:loading.attr="disabled"
                                                    wire:target="toggleStatus({{ $category->id }})"
                                                />
                                            @endif

                                            <x-action-button
                                                icon="pencil"
                                                variant="edit"
                                                label="Edit kategori"
                                                wire:key="category-edit-{{ $category->id }}"
                                                wire:click="openEditModal({{ $category->id }})"
                                            />
                                        @endif

                                        @if ($canDelete)
                                            <x-action-button
                                                icon="trash"
                                                variant="danger"
                                                label="Hapus kategori"
                                                wire:key="category-delete-{{ $category->id }}"
                                                data-confirm-title="Hapus Kategori?"
                                                :data-confirm-text="'Kategori '.$category->name.' akan dihapus permanen.'"
                                                x-on:click="if (window.confirmLivewireDelete) { window.confirmLivewireDelete($wire, 'deleteCategory', {{ $category->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText }); } else if (window.confirm($el.dataset.confirmText)) { $wire.deleteCategory({{ $category->id }}); }"
                                            />
                                        @endif

                                        @if (! $canEdit && ! $canDelete)
                                            <span class="text-xs ui-muted text-slate-500 dark:text-slate-400">—</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($categories->hasPages())
                <div class="mt-5 border-t border-slate-300/70 dark:border-slate-800 pt-4">
                    {{ $categories->links() }}
                </div>
            @endif
        @endif

        <x-slot:footer>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span wire:loading.remove>
                    Menampilkan {{ $categories->count() }} dari {{ number_format($categories->total()) }} kategori.
                </span>
                <span class="font-medium text-indigo-600 dark:text-indigo-400" wire:loading>
                    Memuat data kategori...
                </span>
            </div>
        </x-slot:footer>
    </x-card>

    @if ($showFormModal)
        @php
            $isEditing = $editingCategoryId !== null;
        @endphp

        <x-modal
            id="category-form-modal"
            :title="$isEditing ? 'Edit Kategori' : 'Tambah Kategori Baru'"
            :subtitle="$isEditing ? 'Perbarui nama, slug URL, deskripsi, atau status keaktifan kategori.' : 'Buat kategori baru untuk mengelompokkan berita dan artikel.'"
            max-width="max-w-xl"
            close-action="closeModal"
        >
            <form id="category-form" wire:submit="save" class="flex flex-col gap-4" novalidate>
                <x-input
                    label="Nama Kategori"
                    name="name"
                    type="text"
                    wire:model.live.debounce.250ms="name"
                    placeholder="Contoh: Teknologi"
                    required
                />

                <x-input
                    label="Slug URL"
                    name="slug"
                    type="text"
                    wire:model.live.debounce.250ms="slug"
                    placeholder="teknologi"
                    hint="Dibuat otomatis dari nama kategori jika dikosongkan. Gunakan huruf kecil, angka, dan tanda hubung."
                    required
                />

                <x-textarea
                    label="Deskripsi"
                    name="description"
                    rows="3"
                    wire:model="description"
                    placeholder="Ringkasan singkat mengenai topik yang masuk ke kategori ini (opsional)."
                    hint="Maksimal 500 karakter."
                />

                <x-checkbox
                    label="Aktifkan kategori"
                    name="is_active"
                    wire:model="is_active"
                    description="Kategori aktif dapat langsung dipilih saat penulisan atau pengelolaan artikel."
                />
            </form>

            <x-slot:footer>
                <x-button type="button" variant="secondary" wire:click="closeModal">
                    Batal
                </x-button>

                <x-button type="submit" form="category-form" variant="primary" loading-target="save">
                    {{ $isEditing ? 'Simpan Perubahan' : 'Buat Kategori' }}
                </x-button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
