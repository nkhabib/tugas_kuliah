<div
    class="flex flex-col gap-6"
    x-data
    x-on:keydown.escape.window="if ($wire.showFormModal) { $wire.closeModal(); }"
>
    {{-- Overview Stats --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-stat-card
            label="Total Iklan"
            :value="number_format($stats['total_count'])"
            hint="Seluruh data iklan & slot tersimpan"
            badge="Monetisasi"
        />

        <x-stat-card
            label="Slot Aktif di Beranda"
            :value="$stats['live_slots_count'].' / '.count($placements)"
            hint="Posisi yang sedang tampil saat ini"
        />

        <x-stat-card
            label="Menggunakan Banner"
            :value="number_format($stats['with_banner_count'])"
            hint="Iklan dengan gambar banner terunggah"
        />

        <x-stat-card
            label="Total Klik"
            :value="number_format($stats['total_clicks'])"
            hint="Akumulasi klik tautan iklan aktif"
        />
    </div>

    {{-- Live Visual Overview of the 5 Homepage Ad Slots --}}
    <x-card
        title="Status 5 Posisi Iklan Halaman Utama"
        subtitle="Satu posisi dapat memiliki lebih dari satu iklan. Sistem menampilkan 1 iklan secara acak dari 3 iklan aktif berprioritas tertinggi di setiap permintaan halaman."
    >
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-3">
            @foreach ($placementSummary as $slotKey => $slotInfo)
                @php
                    /** @var \App\Enums\AdPlacement $slotPlacement */
                    $slotPlacement = $slotInfo['placement'];
                    /** @var \App\Models\Advertisement|null $liveAd */
                    $liveAd = $slotInfo['active_ad'];
                    /** @var \App\Models\Advertisement|null $existingAd */
                    $existingAd = $slotInfo['existing_ad'];
                    $liveCount = (int) ($slotInfo['live_count'] ?? 0);
                @endphp
                <div
                    wire:key="slot-summary-{{ $slotKey }}"
                    class="flex flex-col justify-between gap-3 rounded-xl border border-slate-300/80 dark:border-slate-700/80 bg-[#f8fafc] dark:bg-slate-800/60 p-3.5"
                >
                    <div class="space-y-1.5">
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-xs font-semibold ui-text-main text-slate-900 dark:text-slate-100 leading-snug">
                                {{ $slotPlacement->shortLabel() }}
                            </p>
                            @if ($liveCount > 1)
                                <x-badge variant="success">Rotasi {{ min($liveCount, 3) }}</x-badge>
                            @elseif ($liveAd && $liveAd->hasBanner())
                                <x-badge variant="success">Banner</x-badge>
                            @elseif ($liveAd)
                                <x-badge variant="warning">Placeholder</x-badge>
                            @elseif ($existingAd)
                                <x-badge variant="neutral">Nonaktif</x-badge>
                            @else
                                <x-badge variant="neutral">Kosong</x-badge>
                            @endif
                        </div>

                        <p class="text-[11px] ui-muted text-slate-500 dark:text-slate-400">
                            Ukuran ideal: {{ $slotPlacement->defaultSizeHint() }}
                        </p>

                        <p class="text-xs ui-text-main text-slate-700 dark:text-slate-300 truncate">
                            @if ($liveCount > 1)
                                {{ $liveCount }} iklan aktif (acak 3 teratas)
                            @elseif ($liveAd)
                                {{ $liveAd->title }}
                            @elseif ($existingAd)
                                {{ $existingAd->title }} (disembunyikan)
                            @else
                                Layout otomatis menyesuaikan
                            @endif
                        </p>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-200 dark:border-slate-700/70 text-[11px]">
                        <span class="ui-muted text-slate-500 dark:text-slate-400">
                            {{ $slotInfo['total_count'] }} item
                        </span>

                        <div class="flex items-center gap-2">
                            @if ($existingAd && $canEdit)
                                <button
                                    type="button"
                                    wire:click="openEditModal({{ $existingAd->id }})"
                                    class="font-semibold text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 hover:underline cursor-pointer"
                                >
                                    Edit
                                </button>
                            @endif
                            @if ($canCreate)
                                <button
                                    type="button"
                                    wire:click="openCreateModal('{{ $slotPlacement->value }}')"
                                    class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer"
                                >
                                    + Tambah
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </x-card>

    @if ($statusMessage !== '')
        <x-alert type="success" :message="$statusMessage" />
    @endif

    @if ($errorMessage !== '')
        <x-alert type="error" :message="$errorMessage" />
    @endif

    {{-- Main Filter Toolbar + CRUD Table --}}
    <x-card
        title="Daftar Iklan & Banner"
        subtitle="Kelola penayangan, gambar banner, tautan tujuan, label sponsor, prioritas, dan jadwal iklan."
    >
        @if ($canCreate)
            <x-slot:actions>
                <x-button type="button" variant="primary" wire:click="openCreateModal">
                    <x-admin.icon name="plus" class="w-4 h-4" />
                    Tambah Iklan
                </x-button>
            </x-slot:actions>
        @endif

        <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center">
            <div class="min-w-0 flex-1">
                <x-input
                    name="search"
                    type="search"
                    aria-label="Cari iklan"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari judul, sponsor, deskripsi, atau tautan..."
                />
            </div>

            <div class="flex flex-wrap items-center gap-2 lg:flex-nowrap">
                <div class="w-full sm:w-48">
                    <x-select
                        name="placementFilter"
                        aria-label="Filter posisi iklan"
                        wire:model.live="placementFilter"
                    >
                        <option value="">Semua Posisi</option>
                        @foreach ($placements as $placementOption)
                            <option value="{{ $placementOption->value }}">{{ $placementOption->shortLabel() }}</option>
                        @endforeach
                    </x-select>
                </div>

                <div class="w-full sm:w-40">
                    <x-select
                        name="statusFilter"
                        aria-label="Filter status iklan"
                        wire:model.live="statusFilter"
                    >
                        <option value="">Semua Status</option>
                        <option value="live">Tayang</option>
                        <option value="scheduled">Terjadwal</option>
                        <option value="expired">Berakhir</option>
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

        @if ($advertisements->isEmpty())
            <div class="rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-slate-200/40 dark:bg-slate-800/40 px-6 py-12 text-center">
                <p class="text-sm font-semibold ui-text-main text-slate-800 dark:text-slate-200">
                    Tidak ada iklan ditemukan
                </p>
                <p class="mt-1 text-xs ui-muted text-slate-600 dark:text-slate-400">
                    @if ($hasActiveFilters)
                        Coba ubah atau reset filter pencarian Anda.
                    @else
                        Tambahkan iklan pertama untuk mulai mengatur slot promosi di halaman utama.
                    @endif
                </p>
            </div>
        @else
            <div class="overflow-x-auto -mx-5 sm:-mx-6">
                <table class="min-w-full divide-y divide-slate-300/80 dark:divide-slate-800 text-sm">
                    <thead class="bg-slate-200/60 dark:bg-slate-800/70">
                        <tr>
                            <x-sortable-th column="title" label="Iklan & Banner" :sort-by="$sortBy" :sort-dir="$sortDir" />
                            <x-sortable-th column="placement" label="Posisi" :sort-by="$sortBy" :sort-dir="$sortDir" />
                            <x-sortable-th column="is_active" label="Status" :sort-by="$sortBy" :sort-dir="$sortDir" />
                            <x-sortable-th column="priority" label="Prioritas" :sort-by="$sortBy" :sort-dir="$sortDir" />
                            <x-sortable-th column="clicks_count" label="Klik" :sort-by="$sortBy" :sort-dir="$sortDir" />
                            <x-sortable-th column="created_at" label="Dibuat" :sort-by="$sortBy" :sort-dir="$sortDir" />
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                                Aksi
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-200/80 dark:divide-slate-800">
                        @foreach ($advertisements as $ad)
                            @php
                                $state = $ad->scheduleState();
                                $safeLink = $ad->safeLinkUrl();
                                $bannerUrl = $ad->bannerUrl();
                                $stateVariant = match ($state) {
                                    'live' => $ad->hasBanner() ? 'success' : 'warning',
                                    'scheduled' => 'accent',
                                    default => 'neutral',
                                };
                                $stateLabel = match ($state) {
                                    'live' => $ad->hasBanner() ? 'Tayang' : 'Placeholder',
                                    'scheduled' => 'Terjadwal',
                                    'expired' => 'Berakhir',
                                    default => 'Nonaktif',
                                };
                            @endphp
                            <tr wire:key="ad-row-{{ $ad->id }}" class="hover:bg-slate-200/40 dark:hover:bg-slate-800/40 transition-colors">
                                <td class="px-4 py-3.5 align-middle min-w-[240px]">
                                    <div class="flex items-center gap-3">
                                        @if ($bannerUrl)
                                            <img
                                                src="{{ $bannerUrl }}"
                                                alt="{{ $ad->resolvedAltText() }}"
                                                loading="lazy"
                                                class="h-11 w-20 shrink-0 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-900 object-cover"
                                            >
                                        @else
                                            <span class="inline-flex h-11 w-20 shrink-0 items-center justify-center rounded-lg border border-dashed border-slate-300 dark:border-slate-600 bg-slate-100/80 dark:bg-slate-800 text-slate-400 dark:text-slate-500">
                                                <x-admin.icon name="image" class="w-4 h-4" />
                                            </span>
                                        @endif

                                        <div class="min-w-0">
                                            <p class="font-semibold ui-text-main text-slate-900 dark:text-slate-100 truncate max-w-[260px]">
                                                {{ $ad->title }}
                                            </p>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs ui-muted text-slate-500 dark:text-slate-400">
                                                @if ($ad->sponsor_name)
                                                    <span class="truncate max-w-[160px]">{{ $ad->sponsor_name }}</span>
                                                @endif
                                                @if ($safeLink)
                                                    <a
                                                        href="{{ $safeLink }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="text-indigo-600 dark:text-indigo-400 hover:underline truncate max-w-[180px]"
                                                    >
                                                        {{ parse_url($safeLink, PHP_URL_HOST) ?: $safeLink }}
                                                    </a>
                                                @else
                                                    <span>Tanpa tautan</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 align-middle whitespace-nowrap">
                                    <div class="flex flex-col gap-0.5">
                                        <span class="text-xs font-medium ui-text-main text-slate-800 dark:text-slate-200">
                                            {{ $ad->placement->shortLabel() }}
                                        </span>
                                        <span class="text-[11px] ui-muted text-slate-500 dark:text-slate-400">
                                            {{ $ad->resolvedSizeHint() }}
                                        </span>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 align-middle whitespace-nowrap">
                                    <div class="flex flex-col items-start gap-1">
                                        <x-badge :variant="$stateVariant">{{ $stateLabel }}</x-badge>
                                        @if ($ad->starts_at || $ad->ends_at)
                                            <span class="text-[11px] ui-muted text-slate-500 dark:text-slate-400">
                                                {{ $ad->starts_at?->format('d/m/y') ?? 'Sekarang' }} – {{ $ad->ends_at?->format('d/m/y') ?? '∞' }}
                                            </span>
                                        @endif
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 align-middle whitespace-nowrap text-xs font-medium ui-text-main text-slate-700 dark:text-slate-300">
                                    {{ $ad->priority }}
                                </td>

                                <td class="px-4 py-3.5 align-middle whitespace-nowrap text-xs font-semibold ui-text-main text-slate-800 dark:text-slate-200">
                                    {{ number_format($ad->clicks_count) }}
                                </td>

                                <td class="px-4 py-3.5 align-middle whitespace-nowrap text-xs ui-muted text-slate-500 dark:text-slate-400">
                                    {{ $ad->created_at?->translatedFormat('d M Y') ?? '—' }}
                                </td>

                                <td class="px-4 py-3.5 align-middle whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if ($canEdit)
                                            <x-action-button
                                                wire:key="ad-toggle-{{ $ad->id }}-{{ $ad->is_active ? 'on' : 'off' }}"
                                                :icon="$ad->is_active ? 'ban' : 'check'"
                                                :variant="$ad->is_active ? 'deactivate' : 'activate'"
                                                :label="$ad->is_active ? 'Sembunyikan iklan' : 'Tampilkan iklan'"
                                                :data-confirm-title="$ad->is_active ? 'Sembunyikan Iklan?' : 'Tampilkan Iklan?'"
                                                :data-confirm-text="$ad->is_active
                                                    ? 'Iklan “'.$ad->title.'” akan disembunyikan dari halaman utama.'
                                                    : 'Iklan “'.$ad->title.'” akan diaktifkan di posisi '.$ad->placement->shortLabel().'.'"
                                                :data-confirm-button="$ad->is_active ? 'Ya, Sembunyikan' : 'Ya, Tampilkan'"
                                                x-on:click="window.confirmLivewireAction($wire, 'toggleStatus', {{ $ad->id }}, {
                                                    title: $el.dataset.confirmTitle,
                                                    text: $el.dataset.confirmText,
                                                    icon: '{{ $ad->is_active ? 'warning' : 'question' }}',
                                                    confirmText: $el.dataset.confirmButton,
                                                    confirmColor: '{{ $ad->is_active ? '#d97706' : '#059669' }}',
                                                })"
                                            />

                                            <x-action-button
                                                wire:key="ad-edit-{{ $ad->id }}"
                                                icon="pencil"
                                                variant="edit"
                                                label="Edit iklan"
                                                wire:click="openEditModal({{ $ad->id }})"
                                            />
                                        @endif

                                        @if ($canDelete)
                                            <x-action-button
                                                wire:key="ad-delete-{{ $ad->id }}"
                                                icon="trash"
                                                variant="danger"
                                                label="Hapus iklan"
                                                data-confirm-title="Hapus Iklan?"
                                                :data-confirm-text="'Iklan “'.$ad->title.'” beserta file banner-nya akan dihapus permanen.'"
                                                x-on:click="window.confirmLivewireDelete($wire, 'deleteAdvertisement', {{ $ad->id }}, {
                                                    title: $el.dataset.confirmTitle,
                                                    text: $el.dataset.confirmText,
                                                })"
                                            />
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-slot:footer>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between text-xs ui-muted text-slate-600 dark:text-slate-400">
                <span>
                    Menampilkan {{ $advertisements->count() }} dari {{ number_format($advertisements->total()) }} iklan
                </span>

                @if ($advertisements->hasPages())
                    <div>
                        {{ $advertisements->links() }}
                    </div>
                @endif
            </div>
        </x-slot:footer>
    </x-card>

    {{-- Create / Edit Modal --}}
    @if ($showFormModal)
        <x-modal
            id="advertisement-form-modal"
            :title="$editingAdId ? 'Edit Iklan & Banner' : 'Tambah Iklan Baru'"
            subtitle="Atur posisi tampil, unggah banner, tautan tujuan, label sponsor, dan jadwal tayang."
            maxWidth="max-w-2xl"
        >
            <form id="advertisement-form" wire:submit="save" class="space-y-6">
                {{-- Placement & Identity --}}
                <div class="space-y-4">
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        Posisi & Identitas
                    </h3>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-select
                                name="placement"
                                label="Posisi di Halaman Utama"
                                wire:model.live="placement"
                                :error="$errors->first('placement')"
                                required
                            >
                                @foreach ($placements as $placementOption)
                                    <option value="{{ $placementOption->value }}">{{ $placementOption->label() }}</option>
                                @endforeach
                            </x-select>
                            <p class="mt-1 text-[11px] ui-muted text-slate-500 dark:text-slate-400">
                                Ideal: <strong>{{ $selectedPlacement->defaultSizeHint() }}</strong> ({{ $selectedPlacement->dimensionRangeLabel() }}).
                            </p>
                        </div>

                        <x-input
                            name="title"
                            label="Judul / Label Iklan"
                            wire:model="title"
                            placeholder="Mis. Promo Semester Baru"
                            :error="$errors->first('title')"
                            required
                        />

                        <x-input
                            name="sponsor_name"
                            label="Nama Sponsor / Pengiklan"
                            wire:model="sponsor_name"
                            placeholder="Mis. PT Contoh Nusantara"
                            :error="$errors->first('sponsor_name')"
                        />

                        <div class="grid grid-cols-2 gap-3">
                            <x-input
                                name="badge_label"
                                label="Teks Label Kecil"
                                wire:model="badge_label"
                                placeholder="Iklan"
                                :error="$errors->first('badge_label')"
                            />

                            <x-input
                                name="priority"
                                type="number"
                                min="0"
                                max="65535"
                                label="Prioritas"
                                wire:model="priority"
                                :error="$errors->first('priority')"
                            />
                        </div>
                    </div>

                    <x-input
                        name="size_hint"
                        label="Keterangan Ukuran Slot (Placeholder)"
                        wire:model="size_hint"
                        placeholder="Mis. 1200 × 120 px"
                        :error="$errors->first('size_hint')"
                    />
                </div>

                {{-- Banner Upload & Preview --}}
                <div class="space-y-3 pt-4 border-t border-slate-200 dark:border-slate-700">
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        Gambar Banner (Opsional)
                    </h3>

                    <div class="rounded-xl border border-dashed border-slate-300 dark:border-slate-600 bg-slate-100/80 dark:bg-slate-900/50 p-4 space-y-3">
                        @if ($bannerPreviewUrl)
                            <div class="space-y-2">
                                <img
                                    src="{{ $bannerPreviewUrl }}"
                                    alt="Pratinjau banner iklan"
                                    class="max-h-48 w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-200/50 dark:bg-slate-800 object-contain"
                                >
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($bannerFile)
                                        <x-button type="button" variant="secondary" class="px-2.5 py-1 text-xs" wire:click="clearBannerUpload">
                                            Batalkan Pilihan Baru
                                        </x-button>
                                    @elseif ($currentBannerUrl)
                                        <x-button type="button" variant="danger" class="px-2.5 py-1 text-xs" wire:click="markRemoveBanner">
                                            Hapus Banner Saat Ini
                                        </x-button>
                                    @endif
                                </div>
                            </div>
                        @else
                            <p class="text-xs ui-muted text-slate-600 dark:text-slate-400">
                                Belum ada gambar banner. Jika iklan tetap diaktifkan tanpa banner, slot akan menampilkan kotak placeholder profesional sesuai judul, deskripsi, dan keterangan ukuran.
                            </p>
                        @endif

                        <div>
                            <label for="ad-banner-upload" class="sr-only">Unggah banner iklan</label>
                            <input
                                id="ad-banner-upload"
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                wire:model="bannerFile"
                                class="block w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-600 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-slate-50 hover:file:bg-indigo-700 file:cursor-pointer cursor-pointer"
                            >
                            <p class="mt-1.5 text-[11px] ui-muted text-slate-500 dark:text-slate-400">
                                Format PNG, JPG, JPEG, atau WEBP (maks. 2 MB). Validasi ukuran aktif untuk posisi <strong>{{ $selectedPlacement->shortLabel() }}</strong>: {{ $selectedPlacement->dimensionRangeLabel() }}.
                            </p>
                            @error('bannerFile')
                                <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <x-input
                        name="alt_text"
                        label="Teks Alternatif Gambar (Alt Text / SEO)"
                        wire:model="alt_text"
                        placeholder="Jelaskan isi banner untuk aksesibilitas dan mesin pencari"
                        :error="$errors->first('alt_text')"
                    />

                    <x-textarea
                        name="description"
                        label="Deskripsi / Caption / Teks Placeholder"
                        rows="2"
                        wire:model="description"
                        placeholder="Teks singkat untuk placeholder atau keterangan di bawah banner..."
                        :error="$errors->first('description')"
                    />
                </div>

                {{-- Link, Schedule & Options --}}
                <div class="space-y-4 pt-4 border-t border-slate-200 dark:border-slate-700">
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        Tautan, Jadwal & Tampilan
                    </h3>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <x-input
                            name="link_url"
                            type="url"
                            label="Link Tujuan Iklan"
                            wire:model="link_url"
                            placeholder="https://contoh-sponsor.id/promo"
                            :error="$errors->first('link_url')"
                        />

                        <x-input
                            name="cta_text"
                            label="Teks Tombol / Ajakan (Opsional)"
                            wire:model="cta_text"
                            placeholder="Mis. Kunjungi Sponsor"
                            :error="$errors->first('cta_text')"
                        />

                        <x-input
                            name="starts_at"
                            type="datetime-local"
                            label="Mulai Tayang (Opsional)"
                            wire:model="starts_at"
                            :error="$errors->first('starts_at')"
                        />

                        <x-input
                            name="ends_at"
                            type="datetime-local"
                            label="Berakhir Tayang (Opsional)"
                            wire:model="ends_at"
                            :error="$errors->first('ends_at')"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <x-checkbox
                            name="is_active"
                            wire:model="is_active"
                            label="Tampilkan iklan ini di halaman utama"
                        />

                        <x-checkbox
                            name="show_label"
                            wire:model="show_label"
                            label="Tampilkan label transparan (mis. Iklan)"
                        />

                        <x-checkbox
                            name="open_in_new_tab"
                            wire:model="open_in_new_tab"
                            label="Buka tautan di tab baru"
                        />

                        <x-checkbox
                            name="is_sponsored"
                            wire:model="is_sponsored"
                            label="Tandai tautan sebagai sponsored (SEO)"
                        />
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-button type="button" variant="secondary" wire:click="closeModal">
                    Batal
                </x-button>

                <x-button
                    type="submit"
                    form="advertisement-form"
                    variant="primary"
                    loadingTarget="save"
                >
                    {{ $editingAdId ? 'Simpan Perubahan' : 'Simpan Iklan' }}
                </x-button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
