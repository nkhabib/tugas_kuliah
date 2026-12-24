<div class="flex flex-col gap-6">
    @php
        $tabs = [
            ['key' => '', 'label' => 'Semua Antrean', 'count' => $stats['total_count'], 'hint' => 'Seluruh pengajuan yang menunggu tindakan'],
            ['key' => 'publish', 'label' => 'Ajukan Publish', 'count' => $stats['publish_count'], 'hint' => 'Artikel draft siap ditinjau terbit'],
            ['key' => 'edit', 'label' => 'Ajukan Edit', 'count' => $stats['edit_count'], 'hint' => 'Artikel terbit menunggu izin edit'],
            ['key' => 'unpublish', 'label' => 'Ajukan Unpublish', 'count' => $stats['unpublish_count'], 'hint' => 'Permintaan penarikan ke draft'],
            ['key' => 'delete', 'label' => 'Ajukan Hapus', 'count' => $stats['delete_count'], 'hint' => 'Permintaan pemindahan ke sampah'],
        ];
    @endphp

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach ($tabs as $tab)
            @php
                $isActive = $requestTypeFilter === $tab['key'];
            @endphp
            <button
                type="button"
                wire:key="review-tab-{{ $tab['key'] === '' ? 'all' : $tab['key'] }}"
                wire:click="setRequestTypeFilter('{{ $tab['key'] }}')"
                aria-pressed="{{ $isActive ? 'true' : 'false' }}"
                class="ui-surface flex flex-col items-start rounded-xl border p-4 text-left shadow-sm transition cursor-pointer {{ $isActive
                    ? 'border-indigo-500 bg-indigo-50/90 ring-1 ring-indigo-500/30 dark:border-indigo-400 dark:bg-indigo-950/40'
                    : 'border-slate-300/80 bg-[#f5f7fb] hover:border-indigo-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-indigo-700' }}"
            >
                <span class="text-xs font-medium {{ $isActive ? 'text-indigo-700 dark:text-indigo-300' : 'ui-muted text-slate-600 dark:text-slate-400' }}">
                    {{ $tab['label'] }}
                </span>
                <span class="mt-1.5 text-2xl font-bold tabular-nums {{ $isActive ? 'text-indigo-900 dark:text-indigo-100' : 'ui-text-main text-slate-900 dark:text-slate-100' }}">
                    {{ number_format($tab['count']) }}
                </span>
                <span class="mt-1 text-[11px] leading-snug {{ $isActive ? 'text-indigo-700/80 dark:text-indigo-300/80' : 'ui-muted text-slate-500 dark:text-slate-400' }}">
                    {{ $tab['hint'] }}
                </span>
            </button>
        @endforeach
    </div>

    @if ($statusMessage !== '')
        <x-alert type="success" :message="$statusMessage" />
    @endif

    @if ($errorMessage !== '')
        <x-alert type="error" :message="$errorMessage" />
    @endif

    <x-card
        title="Antrean Review & Terbit"
        subtitle="Kelola seluruh pengajuan publish, izin edit, unpublish, dan hapus artikel dari satu halaman."
    >
        <x-slot:actions>
            <a
                href="{{ route('admin.articles.index') }}"
                wire:navigate
                class="ui-btn-secondary inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-200/80 dark:bg-slate-800 px-3.5 py-2 text-xs font-medium text-slate-800 dark:text-slate-100 hover:bg-slate-300/70 dark:hover:bg-slate-700 transition cursor-pointer"
            >
                Semua Berita &amp; Artikel
            </a>
        </x-slot:actions>

        <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center">
            <div class="min-w-0 flex-1">
                <x-input
                    name="search"
                    type="search"
                    aria-label="Cari pengajuan artikel"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari judul artikel, slug, penulis, pengaju, atau alasan..."
                />
            </div>

            <div class="flex flex-wrap items-center gap-2 lg:flex-nowrap">
                <div class="w-full sm:w-44">
                    <x-select name="requestTypeFilter" aria-label="Filter jenis pengajuan" wire:model.live="requestTypeFilter">
                        <option value="">Semua Jenis</option>
                        <option value="publish">Ajukan Publish</option>
                        <option value="edit">Ajukan Edit</option>
                        <option value="unpublish">Ajukan Unpublish</option>
                        <option value="delete">Ajukan Hapus</option>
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
                    <x-button type="button" variant="secondary" class="px-3 py-2 text-xs whitespace-nowrap" wire:click="resetFilters">
                        Reset
                    </x-button>
                @endif
            </div>
        </div>

        @if ($articles->isEmpty())
            <div class="rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-slate-200/40 dark:bg-slate-800/40 px-6 py-12 text-center">
                <p class="text-sm font-semibold ui-text-main text-slate-800 dark:text-slate-200">
                    Tidak ada pengajuan yang menunggu review
                </p>
                <p class="mt-1 text-xs ui-muted text-slate-600 dark:text-slate-400">
                    @if ($hasActiveFilters)
                        Coba ubah atau reset filter pencarian Anda.
                    @else
                        Semua pengajuan publish, edit, unpublish, dan hapus sudah ditinjau.
                    @endif
                </p>
            </div>
        @else
            <div class="overflow-x-auto -mx-5 sm:-mx-6">
                <table class="min-w-full divide-y divide-slate-300/80 dark:divide-slate-800 text-sm">
                    <thead class="bg-slate-200/60 dark:bg-slate-800/70">
                        <tr>
                            <x-sortable-th column="title" label="Artikel" :sort-by="$sortBy" :sort-dir="$sortDir" class="px-5" />
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                Jenis Pengajuan
                            </th>
                            <x-sortable-th column="author" label="Pengaju" :sort-by="$sortBy" :sort-dir="$sortDir" />
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400">
                                Alasan
                            </th>
                            <x-sortable-th column="requested_at" label="Diajukan" :sort-by="$sortBy" :sort-dir="$sortDir" />
                            <th scope="col" class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-300/60 dark:divide-slate-800">
                        @foreach ($articles as $article)
                            @php
                                $isPublishRequest = $article->status === $pendingReviewStatus;
                                $requestType = $article->effectiveRequestType();
                                $requesterName = $isPublishRequest
                                    ? ($article->author?->name ?? 'Penulis terhapus')
                                    : ($article->editRequester?->name ?? $article->author?->name ?? 'Creator');
                                $requestedAt = $isPublishRequest
                                    ? $article->updated_at
                                    : ($article->edit_requested_at ?? $article->updated_at);
                            @endphp
                            <tr wire:key="review-row-{{ $article->id }}" class="hover:bg-slate-200/40 dark:hover:bg-slate-800/40 transition">
                                <td class="px-5 py-3.5 align-middle max-w-md">
                                    <div class="flex items-start gap-3">
                                        @if ($article->featured_image_path)
                                            <img
                                                src="{{ route('admin.articles.cover', ['article' => $article->id]) }}"
                                                alt="{{ $article->featured_image_alt ?: $article->title }}"
                                                loading="lazy"
                                                class="h-12 w-16 shrink-0 rounded-md border border-slate-300/80 dark:border-slate-700 object-cover bg-slate-200 dark:bg-slate-800"
                                            >
                                        @else
                                            <span class="ui-subtle inline-flex h-12 w-16 shrink-0 items-center justify-center rounded-md border border-slate-300/80 dark:border-slate-700 bg-slate-200/70 dark:bg-slate-800 text-slate-400 dark:text-slate-500">
                                                <x-admin.icon name="image" class="w-5 h-5" />
                                            </span>
                                        @endif

                                        <div class="min-w-0">
                                            <a
                                                href="{{ route('admin.articles.show', ['article' => $article->id]) }}"
                                                wire:navigate
                                                class="text-sm font-semibold ui-text-main text-slate-900 dark:text-slate-100 hover:text-indigo-600 dark:hover:text-indigo-400 line-clamp-1"
                                            >
                                                {{ $article->title }}
                                            </a>
                                            <p class="mt-0.5 text-xs font-mono ui-muted text-slate-500 dark:text-slate-400 truncate">
                                                /artikel/{{ $article->slug }}
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-middle">
                                    @if ($isPublishRequest)
                                        <x-badge variant="accent">Ajukan Publish</x-badge>
                                    @else
                                        <x-badge :variant="$requestType === \App\Enums\ArticleRequestType::Delete ? 'danger' : 'warning'">
                                            {{ $requestType->shortActionLabel() }}
                                        </x-badge>
                                    @endif
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-middle">
                                    <span class="text-xs font-medium ui-text-main text-slate-800 dark:text-slate-200">
                                        {{ $requesterName }}
                                    </span>
                                </td>

                                <td class="px-4 py-3.5 align-middle max-w-xs">
                                    <p class="text-xs ui-muted text-slate-600 dark:text-slate-400 line-clamp-2">
                                        @if ($isPublishRequest)
                                            Siap ditinjau untuk dipublikasikan.
                                        @else
                                            {{ $article->edit_request_reason ?: 'Tidak ada catatan alasan.' }}
                                        @endif
                                    </p>
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-middle text-xs ui-muted text-slate-600 dark:text-slate-400">
                                    {{ $requestedAt?->format('d M Y H:i') ?? '—' }}
                                </td>

                                <td class="px-5 py-3.5 whitespace-nowrap text-right align-middle">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <x-action-button
                                            icon="eye"
                                            variant="neutral"
                                            label="Lihat detail artikel"
                                            :href="route('admin.articles.show', ['article' => $article->id])"
                                            wire:key="review-view-{{ $article->id }}"
                                        />

                                        @if ($isPublishRequest)
                                            <x-action-button
                                                icon="check"
                                                variant="activate"
                                                label="Publish Sekarang"
                                                wire:key="review-publish-{{ $article->id }}"
                                                data-confirm-title="Publish Artikel Sekarang?"
                                                :data-confirm-text="'Artikel '.$article->title.' akan langsung diterbitkan.'"
                                                data-confirm-button="Ya, Publish"
                                                x-on:click="if (window.confirmLivewireAction) { window.confirmLivewireAction($wire, 'publishNow', {{ $article->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#059669' }); } else if (window.confirm($el.dataset.confirmText)) { $wire.publishNow({{ $article->id }}); }"
                                                wire:loading.attr="disabled"
                                                wire:target="publishNow({{ $article->id }})"
                                            />
                                            <x-action-button
                                                icon="ban"
                                                variant="deactivate"
                                                label="Kembalikan ke Draft"
                                                wire:key="review-reject-publish-{{ $article->id }}"
                                                data-confirm-title="Kembalikan ke Draft?"
                                                :data-confirm-text="'Pengajuan publish untuk '.$article->title.' akan ditolak dan dikembalikan ke Draft.'"
                                                data-confirm-button="Ya, Kembalikan"
                                                x-on:click="if (window.confirmLivewireAction) { window.confirmLivewireAction($wire, 'rejectPublishRequest', {{ $article->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'warning', confirmText: $el.dataset.confirmButton, confirmColor: '#d97706' }); } else if (window.confirm($el.dataset.confirmText)) { $wire.rejectPublishRequest({{ $article->id }}); }"
                                                wire:loading.attr="disabled"
                                                wire:target="rejectPublishRequest({{ $article->id }})"
                                            />
                                        @else
                                            <x-action-button
                                                icon="clock"
                                                variant="edit"
                                                :label="$requestType->reviewLabel()"
                                                wire:key="review-modal-{{ $article->id }}"
                                                wire:click="openReviewEditRequestModal({{ $article->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="openReviewEditRequestModal({{ $article->id }})"
                                            />
                                            <x-action-button
                                                icon="check"
                                                :variant="$requestType === \App\Enums\ArticleRequestType::Delete ? 'danger' : 'activate'"
                                                :label="$requestType->approveLabel()"
                                                wire:key="review-approve-{{ $article->id }}"
                                                :data-confirm-title="$requestType->approveLabel().'?'"
                                                :data-confirm-text="'Artikel '.$article->title.' '.$requestType->adminApprovalHint()"
                                                :data-confirm-button="'Ya, '.$requestType->approveLabel()"
                                                x-on:click="if (window.confirmLivewireAction) { window.confirmLivewireAction($wire, 'approveEditRequest', {{ $article->id }}, { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#059669' }); } else if (window.confirm($el.dataset.confirmText)) { $wire.approveEditRequest({{ $article->id }}); }"
                                                wire:loading.attr="disabled"
                                                wire:target="approveEditRequest({{ $article->id }})"
                                            />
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
                        Menampilkan {{ $articles->firstItem() }}–{{ $articles->lastItem() }} dari {{ number_format($articles->total()) }} pengajuan
                    @else
                        Menampilkan 0 pengajuan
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
