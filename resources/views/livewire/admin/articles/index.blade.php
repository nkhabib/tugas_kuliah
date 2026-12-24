<div class="flex flex-col gap-6">
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-stat-card label="Total Artikel" :value="number_format($stats['total_count'])" :hint="$canViewAll ? 'Seluruh artikel aktif dari semua penulis' : 'Total artikel aktif yang Anda buat'" :badge="$canViewAll ? 'Semua Penulis' : 'Artikel Saya'" />

        <x-stat-card label="Draft" :value="number_format($stats['draft_count'])" hint="Menunggu penyuntingan atau pengajuan terbit" />

        <x-stat-card label="Terbit" :value="number_format($stats['published_count'])" hint="Artikel yang sudah dipublikasikan" />

        <x-stat-card label="Artikel Unggulan" :value="number_format($stats['featured_count'])" :hint="$stats['trashed_count'] > 0
            ? number_format($stats['trashed_count']) . ' artikel di tempat sampah'
            : 'Ditandai sebagai sorotan utama'" />
    </div>

    @if ($statusMessage !== '')
        <x-alert type="success" :message="$statusMessage" />
    @endif

    @if ($errorMessage !== '')
        <x-alert type="error" :message="$errorMessage" />
    @endif

    @if ($stats['pending_requests_total'] > 0 && ($canBulkPublish || ! $canViewAll))
        @php
            $pendingBreakdown = array_values(array_filter([
                $stats['pending_publish_count'] > 0 ? number_format($stats['pending_publish_count']).' publish' : null,
                $stats['pending_edit_count'] > 0 ? number_format($stats['pending_edit_count']).' edit' : null,
                $stats['pending_unpublish_count'] > 0 ? number_format($stats['pending_unpublish_count']).' unpublish' : null,
                $stats['pending_delete_count'] > 0 ? number_format($stats['pending_delete_count']).' hapus' : null,
            ]));
        @endphp
        <div
            class="ui-subtle flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 dark:border-amber-700/80 bg-amber-50/90 dark:bg-amber-950/30 px-4 py-3 text-sm text-amber-900 dark:text-amber-200"
            role="status"
        >
            <div class="flex items-center gap-2.5 min-w-0">
                <x-admin.icon name="clock" class="w-4 h-4 shrink-0 text-amber-600 dark:text-amber-400" />
                <span>
                    Ada <strong>{{ number_format($stats['pending_requests_total']) }}</strong> pengajuan artikel menunggu persetujuan admin
                    @if ($pendingBreakdown !== [])
                        <span class="text-amber-800/90 dark:text-amber-300/90">({{ implode(', ', $pendingBreakdown) }})</span>.
                    @else
                        .
                    @endif
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <x-button type="button" variant="secondary" class="!px-3 !py-1.5 !text-xs whitespace-nowrap" wire:click="togglePendingEditRequestFilter">
                    {{ $editRequestFilter === 'any_pending' ? 'Tampilkan Semua' : 'Filter Pengajuan' }}
                </x-button>
                @if ($canBulkPublish)
                    <a href="{{ route('admin.articles.reviews') }}" wire:navigate
                        class="ui-btn-primary inline-flex items-center justify-center gap-1.5 whitespace-nowrap rounded-lg bg-indigo-600 dark:bg-indigo-500 px-3 py-1.5 text-xs font-medium text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition cursor-pointer">
                        Buka Review &amp; Terbit
                    </a>
                @endif
            </div>
        </div>
    @endif

    <x-card title="Daftar Berita & Artikel" :subtitle="$canViewAll
        ? 'Menampilkan seluruh artikel portal sesuai hak akses Anda.'
        : 'Anda hanya dapat melihat dan mengelola artikel yang Anda buat sendiri.'">
        @if ($canCreate)
            <x-slot:actions>
                <a href="{{ route('admin.articles.create') }}" wire:navigate
                    class="ui-btn-primary inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-indigo-600 dark:bg-indigo-500 px-4 py-2.5 text-sm font-medium text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition cursor-pointer">
                    <x-admin.icon name="plus" class="w-4 h-4" />
                    Tulis Artikel
                </a>
            </x-slot:actions>
        @endif

        <div class="mb-5 flex flex-col gap-3">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
                <div class="min-w-0 flex-1">
                    <x-input name="search" type="search" aria-label="Cari artikel" wire:model.live.debounce.300ms="search"
                        :placeholder="$canViewAll
                            ? 'Cari judul, slug, ringkasan, atau penulis...'
                            : 'Cari judul, slug, atau ringkasan...'" />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="w-full sm:w-36">
                        <x-select name="statusFilter" aria-label="Filter status artikel" wire:model.live="statusFilter">
                            <option value="">Semua Status</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </x-select>
                    </div>

                    <div class="w-full sm:w-44">
                        <x-select name="editRequestFilter" aria-label="Filter pengajuan artikel" wire:model.live="editRequestFilter">
                            <option value="">Semua Pengajuan</option>
                            <option value="any_pending">Semua Menunggu Review</option>
                            <option value="publish">Ajukan Publish</option>
                            <option value="edit">Ajukan Edit</option>
                            <option value="unpublish">Ajukan Unpublish</option>
                            <option value="delete">Ajukan Hapus</option>
                        </x-select>
                    </div>

                    <div class="w-full sm:w-40">
                        <x-select name="categoryFilter" aria-label="Filter kategori artikel"
                            wire:model.live="categoryFilter">
                            <option value="">Semua Kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </x-select>
                    </div>

                    @if ($canViewAll)
                        <div class="w-full sm:w-40">
                            <x-select name="authorFilter" aria-label="Filter penulis" wire:model.live="authorFilter">
                                <option value="">Semua Penulis</option>
                                @foreach ($authors as $author)
                                    <option wire:key="author-option-{{ $author->id }}" value="{{ $author->id }}">{{ $author->name }}</option>
                                @endforeach
                            </x-select>
                        </div>
                    @endif

                    <div class="w-full sm:w-36">
                        <x-select name="trashFilter" aria-label="Filter data aktif atau tempat sampah"
                            wire:model.live="trashFilter">
                            <option value="">Aktif</option>
                            <option value="only">Tempat Sampah</option>
                        </x-select>
                    </div>

                    <div class="w-full sm:w-28">
                        <x-select name="perPage" aria-label="Jumlah baris per halaman" wire:model.live="perPage">
                            <option value="10">10 / hal</option>
                            <option value="15">15 / hal</option>
                            <option value="25">25 / hal</option>
                            <option value="50">50 / hal</option>
                        </x-select>
                    </div>

                    @if ($hasActiveFilters)
                        <x-button type="button" variant="secondary" class="px-3 py-2 text-xs whitespace-nowrap"
                            wire:click="resetFilters">
                            Reset
                        </x-button>
                    @endif
                </div>
            </div>
        </div>

        @if ($showCheckboxes && count($selectedIds) > 0)
            <div
                class="ui-subtle mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-indigo-300 dark:border-indigo-800 bg-indigo-50/90 dark:bg-indigo-950/40 px-4 py-3">
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <span class="font-semibold text-indigo-900 dark:text-indigo-200">
                        {{ count($selectedIds) }} artikel dipilih
                    </span>
                    <button type="button" wire:click="clearSelection"
                        class="text-xs font-medium text-indigo-700 dark:text-indigo-300 hover:underline cursor-pointer">
                        Batalkan Pilihan
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($trashFilter !== 'only')
                        @if ($canBulkPublish)
                            <x-button type="button" variant="primary" loadingTarget="bulkPublish"
                                class="!px-3 !py-1.5 !text-xs" data-confirm-title="Publish Artikel Terpilih?"
                                :data-confirm-text="count($selectedIds) .
                                    ' artikel terpilih (yang belum terbit) akan langsung diterbitkan.'" data-confirm-button="Ya, Publish"
                                x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#059669' }).then((ok) => { if (ok) $wire.bulkPublish(); })">
                                <x-admin.icon name="check" class="w-3.5 h-3.5" />
                                Publish Terpilih
                            </x-button>

                            <x-button type="button" variant="secondary" loadingTarget="bulkUnpublish"
                                class="!px-3 !py-1.5 !text-xs" data-confirm-title="Unpublish Artikel Terpilih?"
                                :data-confirm-text="count($selectedIds) .
                                    ' artikel terpilih (yang berstatus Terbit) akan dikembalikan ke Draft.'" data-confirm-button="Ya, Unpublish"
                                x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'warning', confirmText: $el.dataset.confirmButton, confirmColor: '#d97706' }).then((ok) => { if (ok) $wire.bulkUnpublish(); })">
                                <x-admin.icon name="ban" class="w-3.5 h-3.5" />
                                Unpublish Terpilih
                            </x-button>
                        @endif

                        @if ($canBulkRequestPublish)
                            <x-button type="button" variant="primary" loadingTarget="bulkRequestPublish"
                                class="!px-3 !py-1.5 !text-xs" data-confirm-title="Ajukan Publish Artikel Terpilih?"
                                :data-confirm-text="count($selectedIds) .
                                    ' artikel Draft terpilih akan diajukan ke admin untuk ditinjau.'" data-confirm-button="Ya, Ajukan"
                                x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#4f46e5' }).then((ok) => { if (ok) $wire.bulkRequestPublish(); })">
                                <x-admin.icon name="check" class="w-3.5 h-3.5" />
                                Ajukan Publish
                            </x-button>

                            <x-button type="button" variant="secondary" loadingTarget="bulkCancelRequestPublish"
                                class="!px-3 !py-1.5 !text-xs" data-confirm-title="Batalkan Pengajuan Publish?"
                                :data-confirm-text="count($selectedIds) .
                                    ' artikel berstatus Menunggu Review akan dikembalikan ke Draft.'" data-confirm-button="Ya, Batalkan"
                                x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'warning', confirmText: $el.dataset.confirmButton, confirmColor: '#d97706' }).then((ok) => { if (ok) $wire.bulkCancelRequestPublish(); })">
                                <x-admin.icon name="ban" class="w-3.5 h-3.5" />
                                Batal Ajukan Publish
                            </x-button>
                        @endif

                        @if ($canBulkDelete)
                            <x-button type="button" variant="danger" loadingTarget="bulkDelete"
                                class="!px-3 !py-1.5 !text-xs" data-confirm-title="Hapus Artikel Terpilih?"
                                :data-confirm-text="count($selectedIds) . ' artikel terpilih akan dipindahkan ke tempat sampah.'" data-confirm-button="Ya, Hapus"
                                x-on:click="window.confirmDelete({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, confirmText: $el.dataset.confirmButton }).then((ok) => { if (ok) $wire.bulkDelete(); })">
                                <x-admin.icon name="trash" class="w-3.5 h-3.5" />
                                Hapus Terpilih
                            </x-button>
                        @endif
                    @elseif ($canBulkDelete)
                        <x-button type="button" variant="danger" loadingTarget="bulkForceDelete"
                            class="!px-3 !py-1.5 !text-xs" data-confirm-title="Hapus Permanen Artikel Terpilih?"
                            :data-confirm-text="count($selectedIds) .
                                ' artikel terpilih beserta gambar sampul dan gambar di dalam konten (yang tidak dipakai artikel lain) akan dihapus permanen.'" data-confirm-button="Ya, Hapus Permanen"
                            x-on:click="window.confirmDelete({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, confirmText: $el.dataset.confirmButton }).then((ok) => { if (ok) $wire.bulkForceDelete(); })">
                            <x-admin.icon name="trash" class="w-3.5 h-3.5" />
                            Hapus Permanen Terpilih
                        </x-button>
                    @endif
                </div>
            </div>
        @endif

        @if ($articles->isEmpty())
            <div
                class="rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-slate-200/40 dark:bg-slate-800/40 px-6 py-12 text-center">
                <p class="text-sm font-semibold ui-text-main text-slate-800 dark:text-slate-200">
                    @if ($trashFilter === 'only')
                        Tempat sampah kosong
                    @else
                        Tidak ada artikel ditemukan
                    @endif
                </p>
                <p class="mt-1 text-xs ui-muted text-slate-600 dark:text-slate-400">
                    @if ($hasActiveFilters)
                        Coba ubah atau reset filter pencarian Anda.
                    @elseif ($canCreate)
                        Klik tombol <strong>Tulis Artikel</strong> untuk mulai membuat artikel pertama.
                    @else
                        Belum ada artikel yang tersedia untuk ditampilkan.
                    @endif
                </p>
            </div>
        @else
            <div class="overflow-x-auto -mx-5 sm:-mx-6">
                <table class="min-w-full divide-y divide-slate-300/80 dark:divide-slate-800 text-sm">
                    <thead class="bg-slate-200/60 dark:bg-slate-800/70">
                        <tr>
                            @if ($showCheckboxes)
                                <th scope="col" class="w-10 pl-5 pr-2 py-3 text-left align-middle">
                                    <input type="checkbox" aria-label="Pilih semua artikel di halaman ini"
                                        wire:model.live="selectAllOnPage"
                                        class="h-4 w-4 rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500 cursor-pointer">
                                </th>
                            @endif
                            <x-sortable-th column="title" label="Artikel" :sort-by="$sortBy" :sort-dir="$sortDir"
                                class="{{ $showCheckboxes ? 'px-4' : 'px-5' }}" />
                            <x-sortable-th column="author" label="Penulis" :sort-by="$sortBy" :sort-dir="$sortDir" />
                            <th scope="col"
                                class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                Kategori
                            </th>
                            <x-sortable-th column="status" label="Status" :sort-by="$sortBy" :sort-dir="$sortDir" />
                            <x-sortable-th column="reading_time_minutes" label="Baca" :sort-by="$sortBy"
                                :sort-dir="$sortDir" />
                            <x-sortable-th column="created_at" label="Dibuat" :sort-by="$sortBy" :sort-dir="$sortDir" />
                            <th scope="col"
                                class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-300/60 dark:divide-slate-800">
                        @foreach ($articles as $article)
                            @php
                                $canUpdate = $actor->can('update', $article);
                                $canPublish = $actor->can('publish', $article);
                                $canUnpublish = $actor->can('unpublish', $article);
                                $canRequestPublish = $actor->can('requestPublish', $article);
                                $canCancelRequestPublish = $actor->can('cancelRequestPublish', $article);
                                $canDelete = $actor->can('delete', $article);
                                $canRestore = $actor->can('restore', $article);
                                $canForceDelete = $actor->can('forceDelete', $article);
                                $canRequestEdit = $actor->can('requestEdit', $article);
                                $canRequestEditType = $actor->can('requestEdit', [$article, \App\Enums\ArticleRequestType::Edit]);
                                $canRequestUnpublishType = $actor->can('requestEdit', [$article, \App\Enums\ArticleRequestType::Unpublish]);
                                $canRequestDeleteType = $actor->can('requestEdit', [$article, \App\Enums\ArticleRequestType::Delete]);
                                $canCancelRequestEdit = $actor->can('cancelRequestEdit', $article);
                                $canReviewEditRequest = $actor->can('reviewEditRequest', $article);
                                $requestType = $article->effectiveRequestType();
                                $isTrashed = $article->trashed();
                            @endphp
                            <tr wire:key="article-row-{{ $article->id }}"
                                class="hover:bg-slate-200/40 dark:hover:bg-slate-800/40 transition {{ in_array((string) $article->id, $selectedIds, true) ? 'bg-indigo-50/70 dark:bg-indigo-950/30' : '' }}">
                                @if ($showCheckboxes)
                                    <td class="w-10 pl-5 pr-2 py-3.5 align-middle">
                                        <input type="checkbox" value="{{ $article->id }}"
                                            aria-label="Pilih artikel {{ $article->title }}"
                                            wire:model.live="selectedIds"
                                            class="h-4 w-4 rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500 cursor-pointer">
                                    </td>
                                @endif
                                <td class="{{ $showCheckboxes ? 'px-4' : 'px-5' }} py-3.5 align-middle max-w-md">
                                    <div class="flex items-start gap-3">
                                        @if ($article->featured_image_path)
                                            <img src="{{ route('admin.articles.cover', ['article' => $article->id]) }}"
                                                alt="{{ $article->featured_image_alt ?: $article->title }}"
                                                loading="lazy"
                                                class="h-12 w-16 shrink-0 rounded-md border border-slate-300/80 dark:border-slate-700 object-cover bg-slate-200 dark:bg-slate-800">
                                        @else
                                            <span
                                                class="ui-subtle inline-flex h-12 w-16 shrink-0 items-center justify-center rounded-md border border-slate-300/80 dark:border-slate-700 bg-slate-200/70 dark:bg-slate-800 text-slate-400 dark:text-slate-500">
                                                <x-admin.icon name="image" class="w-5 h-5" />
                                            </span>
                                        @endif

                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <a href="{{ route('admin.articles.show', ['article' => $article->id]) }}"
                                                    wire:navigate
                                                    class="text-sm font-semibold ui-text-main text-slate-900 dark:text-slate-100 hover:text-indigo-600 dark:hover:text-indigo-400 line-clamp-1">
                                                    {{ $article->title }}
                                                </a>
                                                @if ($article->is_featured)
                                                    <x-badge variant="accent"
                                                        class="!px-2 !py-0.5 !text-[10px]">Unggulan</x-badge>
                                                @endif
                                            </div>
                                            <p
                                                class="mt-0.5 text-xs font-mono ui-muted text-slate-500 dark:text-slate-400 truncate">
                                                /artikel/{{ $article->slug }}
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-middle">
                                    <span class="text-xs font-medium ui-text-main text-slate-800 dark:text-slate-200">
                                        {{ $article->author?->name ?? 'Penulis terhapus' }}
                                    </span>
                                </td>

                                <td class="px-4 py-3.5 align-middle">
                                    <div class="flex flex-wrap gap-1 max-w-48">
                                        @forelse ($article->categories->take(2) as $category)
                                            <x-badge variant="neutral" class="!px-2 !py-0.5 !text-[11px]">
                                                {{ $category->name }}
                                            </x-badge>
                                        @empty
                                            <span class="text-xs ui-muted text-slate-400">—</span>
                                        @endforelse
                                        @if ($article->categories->count() > 2)
                                            <x-badge variant="neutral" class="!px-2 !py-0.5 !text-[11px]">
                                                +{{ $article->categories->count() - 2 }}
                                            </x-badge>
                                        @endif
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-middle">
                                    @if ($isTrashed)
                                        <x-badge variant="danger">Di Sampah</x-badge>
                                    @else
                                        <div class="flex flex-col items-start gap-1">
                                            <x-badge :variant="$article->status->badgeVariant()">
                                                {{ $article->status->label() }}
                                            </x-badge>
                                            @if ($article->edit_request_status === \App\Enums\ArticleEditRequestStatus::Pending && $article->status === \App\Enums\ArticleStatus::Published)
                                                <x-badge variant="warning" class="!px-2 !py-0.5 !text-[10px]">
                                                    {{ $requestType->pendingBadge() }}
                                                </x-badge>
                                            @elseif ($article->edit_request_status === \App\Enums\ArticleEditRequestStatus::Rejected && $article->status === \App\Enums\ArticleStatus::Published)
                                                <x-badge variant="danger" class="!px-2 !py-0.5 !text-[10px]">
                                                    {{ $requestType->rejectedBadge() }}
                                                </x-badge>
                                            @elseif ($article->edit_request_status === \App\Enums\ArticleEditRequestStatus::Approved && $article->status !== \App\Enums\ArticleStatus::Published)
                                                <x-badge variant="success" class="!px-2 !py-0.5 !text-[10px]">
                                                    {{ $requestType->approvedBadge() }}
                                                </x-badge>
                                            @endif
                                        </div>
                                    @endif
                                </td>

                                <td
                                    class="px-4 py-3.5 whitespace-nowrap align-middle text-xs ui-muted text-slate-600 dark:text-slate-400">
                                    ~{{ $article->reading_time_minutes }} mnt
                                </td>

                                <td
                                    class="px-4 py-3.5 whitespace-nowrap align-middle text-xs ui-muted text-slate-600 dark:text-slate-400">
                                    {{ $article->created_at?->format('d M Y') ?? '—' }}
                                </td>

                                <td class="px-5 py-3.5 whitespace-nowrap text-right align-middle">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <x-action-button icon="eye" variant="neutral"
                                            label="Lihat detail artikel" :href="route('admin.articles.show', ['article' => $article->id])"
                                            wire:key="article-view-{{ $article->id }}" />

                                        @if ($canUpdate && !$isTrashed)
                                            <x-action-button icon="pencil" variant="edit" label="Edit artikel"
                                                :href="route('admin.articles.edit', ['article' => $article->id])" wire:key="article-edit-{{ $article->id }}" />
                                        @endif

                                        @if ($canReviewEditRequest && !$isTrashed)
                                            <x-action-button icon="clock" variant="edit"
                                                :label="$requestType->reviewLabel()"
                                                wire:key="article-review-edit-{{ $article->id }}"
                                                wire:click="openReviewEditRequestModal({{ $article->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="openReviewEditRequestModal({{ $article->id }})" />
                                        @elseif ($canRequestEdit && !$isTrashed)
                                            @if ($canRequestEditType)
                                                <x-action-button icon="pencil" variant="neutral"
                                                    label="Ajukan Edit ke Admin"
                                                    wire:key="article-request-edit-{{ $article->id }}"
                                                    wire:click="openEditRequestModal({{ $article->id }}, 'edit')"
                                                    wire:loading.attr="disabled"
                                                    wire:target="openEditRequestModal({{ $article->id }}, 'edit')" />
                                            @endif
                                            @if ($canRequestUnpublishType)
                                                <x-action-button icon="ban" variant="deactivate"
                                                    label="Ajukan Unpublish ke Admin"
                                                    wire:key="article-request-unpublish-{{ $article->id }}"
                                                    wire:click="openEditRequestModal({{ $article->id }}, 'unpublish')"
                                                    wire:loading.attr="disabled"
                                                    wire:target="openEditRequestModal({{ $article->id }}, 'unpublish')" />
                                            @endif
                                            @if ($canRequestDeleteType)
                                                <x-action-button icon="trash" variant="danger"
                                                    label="Ajukan Hapus ke Admin"
                                                    wire:key="article-request-delete-{{ $article->id }}"
                                                    wire:click="openEditRequestModal({{ $article->id }}, 'delete')"
                                                    wire:loading.attr="disabled"
                                                    wire:target="openEditRequestModal({{ $article->id }}, 'delete')" />
                                            @endif
                                        @elseif ($canCancelRequestEdit && !$isTrashed)
                                            <x-action-button icon="ban" variant="deactivate"
                                                :label="$requestType->cancelLabel()"
                                                wire:key="article-cancel-request-edit-{{ $article->id }}"
                                                :data-confirm-title="$requestType->cancelLabel().'?'" :data-confirm-text="'Pengajuan ' .
                                                    $requestType->label() .
                                                    ' untuk ' .
                                                    $article->title .
                                                    ' akan dibatalkan.'"
                                                data-confirm-button="Ya, Batalkan"
                                                x-on:click="if (window.confirmLivewireAction) { window.confirmLivewireAction($wire, 'cancelRequestEdit', {{ $article->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'warning', confirmText: $el.dataset.confirmButton, confirmColor: '#d97706' }); } else if (window.confirm($el.dataset.confirmText)) { $wire.cancelRequestEdit({{ $article->id }}); }"
                                                wire:loading.attr="disabled"
                                                wire:target="cancelRequestEdit({{ $article->id }})" />
                                        @endif

                                        @if ($canPublish && !$isTrashed && $article->status !== \App\Enums\ArticleStatus::Published)
                                            <x-action-button icon="check" variant="activate"
                                                label="Publish Sekarang"
                                                wire:key="article-publish-{{ $article->id }}"
                                                data-confirm-title="Publish Artikel Sekarang?" :data-confirm-text="'Artikel ' . $article->title . ' akan langsung diterbitkan.'"
                                                data-confirm-button="Ya, Publish"
                                                x-on:click="if (window.confirmLivewireAction) { window.confirmLivewireAction($wire, 'publishNow', {{ $article->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#059669' }); } else if (window.confirm($el.dataset.confirmText)) { $wire.publishNow({{ $article->id }}); }"
                                                wire:loading.attr="disabled"
                                                wire:target="publishNow({{ $article->id }})" />
                                        @elseif ($canUnpublish && !$isTrashed && $article->status === \App\Enums\ArticleStatus::Published)
                                            <x-action-button icon="ban" variant="deactivate"
                                                label="Unpublish artikel"
                                                wire:key="article-unpublish-{{ $article->id }}"
                                                data-confirm-title="Unpublish Artikel?" :data-confirm-text="'Artikel ' .
                                                    $article->title .
                                                    ' akan dikembalikan ke status Draft.'"
                                                data-confirm-button="Ya, Unpublish"
                                                x-on:click="if (window.confirmLivewireAction) { window.confirmLivewireAction($wire, 'unpublishArticle', {{ $article->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'warning', confirmText: $el.dataset.confirmButton, confirmColor: '#d97706' }); } else if (window.confirm($el.dataset.confirmText)) { $wire.unpublishArticle({{ $article->id }}); }"
                                                wire:loading.attr="disabled"
                                                wire:target="unpublishArticle({{ $article->id }})" />
                                        @elseif ($canRequestPublish && !$isTrashed && $article->status === \App\Enums\ArticleStatus::Draft)
                                            <x-action-button icon="check" variant="activate"
                                                label="Ajukan Publish ke Admin"
                                                wire:key="article-request-publish-{{ $article->id }}"
                                                data-confirm-title="Ajukan Publish?" :data-confirm-text="'Artikel ' .
                                                    $article->title .
                                                    ' akan diajukan ke admin untuk ditinjau dan diterbitkan.'"
                                                data-confirm-button="Ya, Ajukan"
                                                x-on:click="if (window.confirmLivewireAction) { window.confirmLivewireAction($wire, 'requestPublish', {{ $article->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#4f46e5' }); } else if (window.confirm($el.dataset.confirmText)) { $wire.requestPublish({{ $article->id }}); }"
                                                wire:loading.attr="disabled"
                                                wire:target="requestPublish({{ $article->id }})" />
                                        @elseif ($canCancelRequestPublish && !$isTrashed && $article->status === \App\Enums\ArticleStatus::PendingReview)
                                            <x-action-button icon="ban" variant="deactivate"
                                                label="Batal Ajukan Publish"
                                                wire:key="article-cancel-request-publish-{{ $article->id }}"
                                                data-confirm-title="Batalkan Pengajuan Publish?" :data-confirm-text="'Pengajuan publish untuk ' .
                                                    $article->title .
                                                    ' akan dibatalkan dan kembali ke Draft.'"
                                                data-confirm-button="Ya, Batalkan"
                                                x-on:click="if (window.confirmLivewireAction) { window.confirmLivewireAction($wire, 'cancelRequestPublish', {{ $article->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'warning', confirmText: $el.dataset.confirmButton, confirmColor: '#d97706' }); } else if (window.confirm($el.dataset.confirmText)) { $wire.cancelRequestPublish({{ $article->id }}); }"
                                                wire:loading.attr="disabled"
                                                wire:target="cancelRequestPublish({{ $article->id }})" />
                                        @endif

                                        @if ($canDelete && !$isTrashed)
                                            <x-action-button icon="trash" variant="danger" label="Hapus artikel"
                                                wire:key="article-delete-{{ $article->id }}"
                                                data-confirm-title="Pindahkan ke Tempat Sampah?" :data-confirm-text="'Artikel ' .
                                                    $article->title .
                                                    ' akan dipindahkan ke tempat sampah dan masih bisa dipulihkan.'"
                                                data-confirm-button="Ya, Hapus"
                                                x-on:click="if (window.confirmLivewireDelete) { window.confirmLivewireDelete($wire, 'deleteArticle', {{ $article->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, confirmText: $el.dataset.confirmButton }); } else if (window.confirm($el.dataset.confirmText)) { $wire.deleteArticle({{ $article->id }}); }"
                                                wire:loading.attr="disabled"
                                                wire:target="deleteArticle({{ $article->id }})" />
                                        @elseif ($isTrashed)
                                            @if ($canRestore)
                                                <x-action-button icon="check" variant="activate"
                                                    label="Pulihkan artikel"
                                                    wire:key="article-restore-{{ $article->id }}"
                                                    data-confirm-title="Pulihkan Artikel?" :data-confirm-text="'Artikel ' .
                                                        $article->title .
                                                        ' akan dipulihkan dari tempat sampah.'"
                                                    data-confirm-button="Ya, Pulihkan"
                                                    x-on:click="if (window.confirmLivewireAction) { window.confirmLivewireAction($wire, 'restoreArticle', {{ $article->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#059669' }); } else if (window.confirm($el.dataset.confirmText)) { $wire.restoreArticle({{ $article->id }}); }"
                                                    wire:loading.attr="disabled"
                                                    wire:target="restoreArticle({{ $article->id }})" />
                                            @endif

                                            @if ($canForceDelete)
                                                <x-action-button icon="trash" variant="danger"
                                                    label="Hapus permanen"
                                                    wire:key="article-force-delete-{{ $article->id }}"
                                                    data-confirm-title="Hapus Artikel Secara Permanen?"
                                                    :data-confirm-text="'Artikel ' .
                                                        $article->title .
                                                        ' beserta gambar sampul dan gambar kontennya akan dihapus permanen dan tidak dapat dikembalikan.'" data-confirm-button="Ya, Hapus Permanen"
                                                    x-on:click="if (window.confirmLivewireDelete) { window.confirmLivewireDelete($wire, 'forceDeleteArticle', {{ $article->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, confirmText: $el.dataset.confirmButton }); } else if (window.confirm($el.dataset.confirmText)) { $wire.forceDeleteArticle({{ $article->id }}); }"
                                                    wire:loading.attr="disabled"
                                                    wire:target="forceDeleteArticle({{ $article->id }})" />
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($articles->hasPages())
                <div class="mt-5">
                    {{ $articles->links() }}
                </div>
            @endif
        @endif

        <x-slot:footer>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span>
                    @if ($articles->total() > 0)
                        Menampilkan {{ $articles->firstItem() }}–{{ $articles->lastItem() }} dari
                        {{ number_format($articles->total()) }} artikel
                    @else
                        Menampilkan 0 artikel
                    @endif
                </span>
                <span wire:loading class="text-indigo-600 dark:text-indigo-400 font-medium">
                    Memuat data...
                </span>
            </div>
        </x-slot:footer>
    </x-card>

    @include('livewire.admin.articles._edit-request-modals')
</div>
