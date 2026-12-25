@php
    $requestType = $article->effectiveRequestType();
@endphp
<div class="flex flex-col gap-6">
    {{-- Top header strip --}}
    <div class="ui-surface flex flex-col gap-4 rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-5 shadow-sm lg:flex-row lg:items-center lg:justify-between">
        <div class="min-w-0">
            <a
                href="{{ route('admin.articles.index') }}"
                wire:navigate
                class="inline-flex items-center gap-1.5 text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline mb-2"
            >
                <span aria-hidden="true">&larr;</span>
                Kembali ke Berita &amp; Artikel
            </a>

            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl font-semibold ui-text-main text-slate-900 dark:text-slate-100 break-words">
                    {{ $article->title }}
                </h1>

                @if ($article->trashed())
                    <x-badge variant="danger">Di Tempat Sampah</x-badge>
                @else
                    <x-badge :variant="$article->status->badgeVariant()">
                        {{ $article->status->label() }}
                    </x-badge>
                @endif

                @if ($article->is_featured)
                    <x-badge variant="accent">Unggulan</x-badge>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if ($canUpdate && ! $article->trashed())
                <a
                    href="{{ route('admin.articles.edit', ['article' => $article->id]) }}"
                    wire:navigate
                    class="ui-btn-secondary inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-200/80 dark:bg-slate-800 px-4 py-2.5 text-sm font-medium text-slate-800 dark:text-slate-100 hover:bg-slate-300/70 dark:hover:bg-slate-700 transition cursor-pointer"
                >
                    <x-admin.icon name="pencil" class="w-4 h-4" />
                    Edit
                </a>
            @elseif ($canRequestEdit)
                @if ($canRequestEditType)
                    <x-button
                        type="button"
                        variant="secondary"
                        loadingTarget="openEditRequestModal({{ $article->id }}, 'edit')"
                        wire:click="openEditRequestModal({{ $article->id }}, 'edit')"
                    >
                        <x-admin.icon name="pencil" class="w-4 h-4" />
                        {{ $hasRejectedEditNotice && $requestType === \App\Enums\ArticleRequestType::Edit ? 'Ajukan Edit Lagi' : 'Ajukan Edit ke Admin' }}
                    </x-button>
                @endif
                @if ($canRequestUnpublishType)
                    <x-button
                        type="button"
                        variant="secondary"
                        loadingTarget="openEditRequestModal({{ $article->id }}, 'unpublish')"
                        wire:click="openEditRequestModal({{ $article->id }}, 'unpublish')"
                    >
                        <x-admin.icon name="ban" class="w-4 h-4" />
                        Ajukan Unpublish
                    </x-button>
                @endif
                @if ($canRequestDeleteType)
                    <x-button
                        type="button"
                        variant="danger"
                        loadingTarget="openEditRequestModal({{ $article->id }}, 'delete')"
                        wire:click="openEditRequestModal({{ $article->id }}, 'delete')"
                    >
                        <x-admin.icon name="trash" class="w-4 h-4" />
                        Ajukan Hapus
                    </x-button>
                @endif
            @elseif ($canCancelRequestEdit)
                <x-button
                    type="button"
                    variant="secondary"
                    loadingTarget="cancelRequestEdit"
                    :data-confirm-title="$requestType->cancelLabel().'?'"
                    :data-confirm-text="'Pengajuan '.$requestType->label().' untuk '.$article->title.' akan dibatalkan.'"
                    data-confirm-button="Ya, Batalkan"
                    x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'warning', confirmText: $el.dataset.confirmButton, confirmColor: '#d97706' }).then((ok) => { if (ok) $wire.cancelRequestEdit({{ $article->id }}); })"
                >
                    <x-admin.icon name="ban" class="w-4 h-4" />
                    {{ $requestType->cancelLabel() }}
                </x-button>
            @endif

            @if ($canReviewEditRequest)
                <x-button
                    type="button"
                    variant="primary"
                    loadingTarget="openReviewEditRequestModal"
                    wire:click="openReviewEditRequestModal({{ $article->id }})"
                >
                    <x-admin.icon name="clock" class="w-4 h-4" />
                    {{ $requestType->reviewLabel() }}
                </x-button>
            @endif

            @if ($canPublishNow)
                <x-button
                    type="button"
                    variant="primary"
                    loadingTarget="publishNow"
                    data-confirm-title="Publish Artikel Sekarang?"
                    :data-confirm-text="'Artikel '.$article->title.' akan langsung diterbitkan.'"
                    data-confirm-button="Ya, Publish"
                    x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#059669' }).then((ok) => { if (ok) $wire.publishNow(); })"
                >
                    <x-admin.icon name="check" class="w-4 h-4" />
                    Publish Sekarang
                </x-button>
            @elseif ($canUnpublish)
                <x-button
                    type="button"
                    variant="secondary"
                    loadingTarget="unpublishArticle"
                    data-confirm-title="Unpublish Artikel?"
                    :data-confirm-text="'Artikel '.$article->title.' akan dikembalikan ke status Draft.'"
                    data-confirm-button="Ya, Unpublish"
                    x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'warning', confirmText: $el.dataset.confirmButton, confirmColor: '#d97706' }).then((ok) => { if (ok) $wire.unpublishArticle(); })"
                >
                    <x-admin.icon name="ban" class="w-4 h-4" />
                    Unpublish
                </x-button>
            @elseif ($canRequestPublish)
                <x-button
                    type="button"
                    variant="primary"
                    loadingTarget="requestPublish"
                    data-confirm-title="Ajukan Publish?"
                    :data-confirm-text="'Artikel '.$article->title.' akan diajukan ke admin untuk ditinjau dan diterbitkan.'"
                    data-confirm-button="Ya, Ajukan"
                    x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#4f46e5' }).then((ok) => { if (ok) $wire.requestPublish(); })"
                >
                    <x-admin.icon name="check" class="w-4 h-4" />
                    Ajukan Publish
                </x-button>
            @elseif ($canCancelRequestPublish)
                <x-button
                    type="button"
                    variant="secondary"
                    loadingTarget="cancelRequestPublish"
                    data-confirm-title="Batalkan Pengajuan Publish?"
                    :data-confirm-text="'Pengajuan publish untuk '.$article->title.' akan dibatalkan dan kembali ke Draft.'"
                    data-confirm-button="Ya, Batalkan"
                    x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'warning', confirmText: $el.dataset.confirmButton, confirmColor: '#d97706' }).then((ok) => { if (ok) $wire.cancelRequestPublish(); })"
                >
                    <x-admin.icon name="ban" class="w-4 h-4" />
                    Batal Ajukan Publish
                </x-button>
            @endif

            @if ($canDelete && ! $article->trashed())
                <x-button
                    type="button"
                    variant="danger"
                    loadingTarget="deleteArticle"
                    data-confirm-title="Pindahkan ke Tempat Sampah?"
                    :data-confirm-text="'Artikel '.$article->title.' akan dipindahkan ke tempat sampah dan masih bisa dipulihkan.'"
                    data-confirm-button="Ya, Hapus"
                    x-on:click="window.confirmDelete({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, confirmText: $el.dataset.confirmButton }).then((ok) => { if (ok) $wire.deleteArticle(); })"
                >
                    <x-admin.icon name="trash" class="w-4 h-4" />
                    Hapus
                </x-button>
            @elseif ($article->trashed())
                @if ($canRestore)
                    <x-button
                        type="button"
                        variant="primary"
                        loadingTarget="restoreArticle"
                        data-confirm-title="Pulihkan Artikel?"
                        :data-confirm-text="'Artikel '.$article->title.' akan dipulihkan dari tempat sampah.'"
                        data-confirm-button="Ya, Pulihkan"
                        x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#059669' }).then((ok) => { if (ok) $wire.restoreArticle(); })"
                    >
                        <x-admin.icon name="check" class="w-4 h-4" />
                        Pulihkan
                    </x-button>
                @endif

                @if ($canForceDelete)
                    <x-button
                        type="button"
                        variant="danger"
                        loadingTarget="forceDeleteArticle"
                        data-confirm-title="Hapus Artikel Secara Permanen?"
                        :data-confirm-text="'Artikel '.$article->title.' beserta gambar sampul dan gambar kontennya akan dihapus permanen dan tidak dapat dikembalikan.'"
                        data-confirm-button="Ya, Hapus Permanen"
                        x-on:click="window.confirmDelete({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, confirmText: $el.dataset.confirmButton }).then((ok) => { if (ok) $wire.forceDeleteArticle(); })"
                    >
                        <x-admin.icon name="trash" class="w-4 h-4" />
                        Hapus Permanen
                    </x-button>
                @endif
            @endif
        </div>
    </div>

    @if ($statusMessage !== '')
        <x-alert type="success" :message="$statusMessage" />
    @endif

    @if ($errorMessage !== '')
        <x-alert type="error" :message="$errorMessage" />
    @endif

    @if ($canReviewEditRequest)
        <div
            class="ui-subtle flex flex-col gap-3 rounded-xl border border-amber-300 dark:border-amber-700/80 bg-amber-50/90 dark:bg-amber-950/30 p-4 text-sm text-amber-950 dark:text-amber-100 sm:flex-row sm:items-center sm:justify-between"
            role="status"
        >
            <div class="min-w-0">
                <p class="font-semibold flex items-center gap-2">
                    <x-admin.icon name="clock" class="w-4 h-4 text-amber-600 dark:text-amber-400" />
                    Pengajuan {{ $requestType->label() }} Menunggu Tinjauan
                </p>
                <p class="mt-1 text-xs text-amber-900/90 dark:text-amber-200/90">
                    Diajukan oleh <strong>{{ $article->editRequester?->name ?? $article->author?->name ?? 'Creator' }}</strong>
                    pada {{ $article->edit_requested_at?->format('d M Y H:i') ?? '—' }}.
                    @if ($article->edit_request_reason)
                        Alasan: "{{ $article->edit_request_reason }}"
                    @else
                        Tidak ada catatan alasan.
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <x-button
                    type="button"
                    variant="secondary"
                    class="!px-3 !py-1.5 !text-xs"
                    wire:click="openReviewEditRequestModal({{ $article->id }})"
                >
                    Tinjau / Tolak
                </x-button>
                <x-button
                    type="button"
                    :variant="$requestType === \App\Enums\ArticleRequestType::Delete ? 'danger' : 'primary'"
                    loadingTarget="approveEditRequest"
                    class="!px-3 !py-1.5 !text-xs"
                    :data-confirm-title="$requestType->approveLabel().'?'"
                    :data-confirm-text="'Artikel '.$article->title.' '.$requestType->adminApprovalHint()"
                    :data-confirm-button="'Ya, '.$requestType->approveLabel()"
                    x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, icon: 'question', confirmText: $el.dataset.confirmButton, confirmColor: '#059669' }).then((ok) => { if (ok) $wire.approveEditRequest({{ $article->id }}); })"
                >
                    <x-admin.icon name="check" class="w-3.5 h-3.5" />
                    {{ $requestType->approveLabel() }}
                </x-button>
            </div>
        </div>
    @elseif ($canCancelRequestEdit)
        <div
            class="ui-subtle flex flex-col gap-2 rounded-xl border border-amber-300 dark:border-amber-700/80 bg-amber-50/90 dark:bg-amber-950/30 p-4 text-sm text-amber-950 dark:text-amber-100"
            role="status"
        >
            <p class="font-semibold flex items-center gap-2">
                <x-admin.icon name="clock" class="w-4 h-4 text-amber-600 dark:text-amber-400" />
                Pengajuan {{ $requestType->label() }} Sedang Menunggu Persetujuan Admin
            </p>
            <p class="text-xs text-amber-900/90 dark:text-amber-200/90">
                Artikel tetap tayang sebagai <strong>Terbit</strong> selama menunggu tinjauan.
                @if ($article->edit_request_reason)
                    Alasan Anda: "{{ $article->edit_request_reason }}"
                @endif
            </p>
        </div>
    @elseif ($hasApprovedEditNotice)
        <x-alert
            type="success"
            :message="$requestType === \App\Enums\ArticleRequestType::Unpublish
                ? 'Pengajuan unpublish telah disetujui admin. Artikel dikembalikan ke status Draft.'
                : 'Izin edit telah disetujui admin. Silakan perbarui isi artikel, lalu klik Ajukan Publish kembali setelah selesai.'"
        />
    @elseif ($hasRejectedEditNotice)
        <x-alert
            type="error"
            :message="'Pengajuan '.strtolower($requestType->label()).' ditolak'.($article->edit_request_rejection_reason ? ': '.$article->edit_request_rejection_reason : '.').' Anda dapat mengajukan ulang bila diperlukan.'"
        />
    @elseif ($isLockedPublishedForCreator)
        @php
            $allowedRequestLabels = array_values(array_filter([
                $canRequestEditType ? 'Ajukan Edit' : null,
                $canRequestUnpublishType ? 'Ajukan Unpublish' : null,
                $canRequestDeleteType ? 'Ajukan Hapus' : null,
            ]));
            $lockedMessage = $allowedRequestLabels !== []
                ? 'Artikel yang sudah berstatus Terbit tidak dapat diedit atau dihapus langsung. Gunakan tombol '.implode(', ', $allowedRequestLabels).' untuk meminta persetujuan admin.'
                : 'Artikel yang sudah berstatus Terbit tidak dapat diedit atau dihapus langsung oleh akun Anda.';
        @endphp
        <x-alert
            type="info"
            :message="$lockedMessage"
        />
    @endif

    @if ($article->trashed())
        <x-alert
            type="error"
            :message="'Artikel ini berada di tempat sampah (dihapus pada '.($article->deleted_at?->format('d M Y H:i') ?? '—').'). Gunakan tombol Pulihkan untuk mengembalikannya.'"
        />
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        {{-- Main reading column --}}
        <div class="xl:col-span-8 flex flex-col gap-6 min-w-0">
            <x-card>
                @if ($coverUrl)
                    <figure class="mb-6 overflow-hidden rounded-xl border border-slate-300/80 dark:border-slate-700 bg-slate-200 dark:bg-slate-950">
                        <img
                            src="{{ $coverUrl }}"
                            alt="{{ $article->featured_image_alt ?: $article->title }}"
                            class="w-full max-h-[26rem] object-cover"
                        >
                        @if ($article->featured_image_caption)
                            <figcaption class="border-t border-slate-300/80 dark:border-slate-800 px-4 py-2 text-xs ui-muted text-slate-600 dark:text-slate-400">
                                {{ $article->featured_image_caption }}
                            </figcaption>
                        @endif
                    </figure>
                @endif

                <div class="mb-5 flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-slate-300/80 dark:border-slate-800 pb-4 text-xs ui-muted text-slate-600 dark:text-slate-400">
                    <span>
                        Penulis: <strong class="ui-text-main text-slate-900 dark:text-slate-100">{{ $article->author?->name ?? 'Penulis terhapus' }}</strong>
                    </span>
                    <span aria-hidden="true">•</span>
                    <span>{{ $article->created_at?->format('d M Y H:i') ?? '—' }}</span>
                    <span aria-hidden="true">•</span>
                    <span>{{ number_format($wordCount) }} kata (~{{ $article->reading_time_minutes }} mnt baca)</span>
                    <span aria-hidden="true">•</span>
                    <span>{{ number_format($article->views_count) }} tayangan</span>
                </div>

                @if ($article->excerpt)
                    <p class="mb-6 rounded-lg border-l-4 border-indigo-500 bg-slate-200/50 dark:bg-slate-800/50 px-4 py-3 text-sm italic leading-relaxed ui-text-main text-slate-700 dark:text-slate-300">
                        {{ $article->excerpt }}
                    </p>
                @endif

                <div class="space-y-3 text-sm leading-relaxed ui-text-main text-slate-800 dark:text-slate-200 [&_h1]:text-2xl [&_h1]:font-bold [&_h1]:mt-4 [&_h1]:mb-2 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:mt-5 [&_h2]:mb-2 [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:mt-4 [&_h3]:mb-1.5 [&_ul]:list-disc [&_ul]:pl-6 [&_ul]:space-y-1 [&_ol]:list-decimal [&_ol]:pl-6 [&_ol]:space-y-1 [&_blockquote]:border-l-4 [&_blockquote]:border-indigo-500 [&_blockquote]:pl-4 [&_blockquote]:italic [&_blockquote]:text-slate-600 dark:[&_blockquote]:text-slate-400 [&_code]:rounded [&_code]:bg-slate-200 dark:[&_code]:bg-slate-800 [&_code]:px-1.5 [&_code]:py-0.5 [&_code]:font-mono [&_code]:text-xs [&_pre]:rounded-lg [&_pre]:bg-slate-900 [&_pre]:text-slate-100 [&_pre]:p-3 [&_pre]:overflow-x-auto [&_a]:text-indigo-600 dark:[&_a]:text-indigo-400 [&_a]:underline [&_hr]:border-slate-300 dark:[&_hr]:border-slate-700 [&_hr]:my-4 [&_img]:max-w-full [&_img]:h-auto [&_img]:rounded-lg [&_img]:my-4 [&_img]:border [&_img]:border-slate-300 dark:[&_img]:border-slate-700">
                    {!! $renderedHtml !!}
                </div>
            </x-card>

            {{-- Article History Timeline (reuses activity_log cleanly) --}}
            <x-card
                title="Riwayat Artikel"
                :subtitle="'Catatan aktivitas pembuatan, penyuntingan, pengajuan, penerbitan, dan penghapusan artikel ('.number_format($historyTotal).' riwayat).' "
            >
                @if ($canViewGlobalActivityLogs)
                    <x-slot:actions>
                        <a
                            href="{{ route('admin.activity-logs.index', ['log' => 'articles']) }}"
                            wire:navigate
                            class="text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline whitespace-nowrap"
                        >
                            Log Aktivitas Global &rarr;
                        </a>
                    </x-slot:actions>
                @endif

                <div class="mb-5 flex flex-wrap items-center gap-1.5">
                    @foreach ([
                        'all' => 'Semua',
                        'edit' => 'Edit',
                        'publish' => 'Publish',
                        'request' => 'Pengajuan',
                        'delete' => 'Hapus',
                    ] as $filterKey => $filterLabel)
                        @php
                            $isActiveHistoryFilter = $historyFilter === $filterKey;
                        @endphp
                        <button
                            type="button"
                            wire:key="history-filter-{{ $filterKey }}"
                            wire:click="setHistoryFilter('{{ $filterKey }}')"
                            aria-pressed="{{ $isActiveHistoryFilter ? 'true' : 'false' }}"
                            class="rounded-full border px-3 py-1 text-xs font-medium transition cursor-pointer {{ $isActiveHistoryFilter
                                ? 'border-indigo-500 bg-indigo-600 text-slate-50 dark:bg-indigo-500 dark:border-indigo-400'
                                : 'border-slate-300 dark:border-slate-700 bg-slate-200/70 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:border-indigo-400' }}"
                        >
                            {{ $filterLabel }}
                        </button>
                    @endforeach
                </div>

                @if ($historyItems->isEmpty())
                    <div class="rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-slate-200/40 dark:bg-slate-800/40 px-5 py-8 text-center">
                        <p class="text-xs ui-muted text-slate-600 dark:text-slate-400">
                            Belum ada riwayat aktivitas untuk filter ini.
                        </p>
                    </div>
                @else
                    <ol class="relative border-l border-slate-300 dark:border-slate-700 ml-2 space-y-5">
                        @foreach ($historyItems as $item)
                            @php
                                $eventLabel = \App\Support\ActivityLogPresenter::eventLabel($item->event);
                                $badgeVariant = \App\Support\ActivityLogPresenter::eventBadgeVariant($item->event);
                                $summary = \App\Support\ActivityLogPresenter::summarizeForArticle($item);
                                $actorName = $item->causer?->name ?? 'Sistem';
                            @endphp
                            <li wire:key="article-history-{{ $item->id }}" class="pl-5 relative">
                                <span
                                    aria-hidden="true"
                                    class="absolute -left-[5px] top-1.5 h-2.5 w-2.5 rounded-full bg-indigo-500 ring-4 ring-[#f5f7fb] dark:ring-slate-900"
                                ></span>
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-badge :variant="$badgeVariant" class="!px-2 !py-0.5 !text-[11px]">
                                        {{ $eventLabel }}
                                    </x-badge>
                                    <span class="text-xs font-semibold ui-text-main text-slate-900 dark:text-slate-100">
                                        {{ $actorName }}
                                    </span>
                                    <span class="text-xs ui-muted text-slate-500 dark:text-slate-400">
                                        {{ $item->created_at?->format('d M Y H:i') ?? '—' }}
                                        @if ($item->created_at)
                                            ({{ $item->created_at->locale('id')->diffForHumans() }})
                                        @endif
                                    </span>
                                </div>
                                <p class="mt-1 text-xs leading-relaxed ui-muted text-slate-600 dark:text-slate-300">
                                    {{ $summary }}
                                </p>
                            </li>
                        @endforeach
                    </ol>

                    @if ($historyHasMore)
                        <div class="mt-5 pt-4 border-t border-slate-300/70 dark:border-slate-800 text-center">
                            <x-button
                                type="button"
                                variant="secondary"
                                loadingTarget="loadMoreHistory"
                                class="!px-4 !py-1.5 !text-xs"
                                wire:click="loadMoreHistory"
                            >
                                Muat Lebih Banyak
                            </x-button>
                        </div>
                    @endif
                @endif
            </x-card>
        </div>

        {{-- Metadata sidebar --}}
        <div class="xl:col-span-4 flex flex-col gap-6 min-w-0">
            <x-card title="Informasi Artikel" subtitle="Ringkasan metadata dan pengaturan artikel.">
                <dl class="divide-y divide-slate-300/70 dark:divide-slate-800 text-xs">
                    <div class="py-2.5 flex items-center justify-between gap-3">
                        <dt class="ui-muted text-slate-500 dark:text-slate-400">ID</dt>
                        <dd class="font-mono font-semibold ui-text-main text-slate-900 dark:text-slate-100">#{{ $article->id }}</dd>
                    </div>
                    <div class="py-2.5 flex flex-col gap-1">
                        <dt class="ui-muted text-slate-500 dark:text-slate-400">Slug URL</dt>
                        <dd class="font-mono text-slate-800 dark:text-slate-200 break-all">/artikel/{{ $article->slug }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-3">
                        <dt class="ui-muted text-slate-500 dark:text-slate-400">Status</dt>
                        <dd>
                            <x-badge :variant="$article->trashed() ? 'danger' : $article->status->badgeVariant()">
                                {{ $article->trashed() ? 'Di Tempat Sampah' : $article->status->label() }}
                            </x-badge>
                        </dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-3">
                        <dt class="ui-muted text-slate-500 dark:text-slate-400">Komentar</dt>
                        <dd class="font-medium ui-text-main text-slate-900 dark:text-slate-100">
                            {{ $article->allow_comments ? 'Diizinkan' : 'Nonaktif' }}
                        </dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-3">
                        <dt class="ui-muted text-slate-500 dark:text-slate-400">Terakhir Diperbarui</dt>
                        <dd class="ui-text-main text-slate-900 dark:text-slate-100">{{ $article->updated_at?->format('d M Y H:i') ?? '—' }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-3">
                        <dt class="ui-muted text-slate-500 dark:text-slate-400">Tanggal Terbit</dt>
                        <dd class="ui-text-main text-slate-900 dark:text-slate-100">{{ $article->published_at?->format('d M Y H:i') ?? 'Belum diterbitkan' }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-3">
                        <dt class="ui-muted text-slate-500 dark:text-slate-400">Dibuat oleh</dt>
                        <dd class="font-medium ui-text-main text-slate-900 dark:text-slate-100">{{ $article->author?->name ?? 'Penulis terhapus' }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-3">
                        <dt class="ui-muted text-slate-500 dark:text-slate-400">Terakhir diedit oleh</dt>
                        <dd class="font-medium ui-text-main text-slate-900 dark:text-slate-100">{{ $article->editor?->name ?? 'Belum pernah diedit' }}</dd>
                    </div>
                    @if ($article->publisher)
                        <div class="py-2.5 flex items-center justify-between gap-3">
                            <dt class="ui-muted text-slate-500 dark:text-slate-400">Diterbitkan oleh</dt>
                            <dd class="font-medium ui-text-main text-slate-900 dark:text-slate-100">{{ $article->publisher->name }}</dd>
                        </div>
                    @endif
                    @if ($article->trashed() && $article->deleter)
                        <div class="py-2.5 flex items-center justify-between gap-3">
                            <dt class="ui-muted text-slate-500 dark:text-slate-400">Dihapus oleh</dt>
                            <dd class="font-medium text-red-600 dark:text-red-400">{{ $article->deleter->name }}</dd>
                        </div>
                    @endif
                </dl>
            </x-card>

            <x-card title="Kategori & Tag">
                <div class="flex flex-col gap-4">
                    <div>
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-400">
                            Kategori ({{ $article->categories->count() }})
                        </p>
                        <div class="flex flex-wrap gap-1.5">
                            @forelse ($article->categories as $category)
                                <x-badge variant="accent">{{ $category->name }}</x-badge>
                            @empty
                                <span class="text-xs ui-muted text-slate-500">Tanpa kategori</span>
                            @endforelse
                        </div>
                    </div>

                    <div class="border-t border-slate-300/70 dark:border-slate-800 pt-3">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-400">
                            Tag ({{ count($article->tags ?? []) }})
                        </p>
                        <div class="flex flex-wrap gap-1.5">
                            @forelse ($article->tags ?? [] as $tag)
                                <x-badge variant="neutral">#{{ $tag }}</x-badge>
                            @empty
                                <span class="text-xs ui-muted text-slate-500">Tanpa tag</span>
                            @endforelse
                        </div>
                    </div>
                </div>
            </x-card>

            <x-card title="Pratinjau SEO">
                <div class="ui-subtle rounded-lg border border-slate-300/80 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-950/70 p-4">
                    <p class="text-xs text-slate-600 dark:text-slate-400 truncate">
                        {{ url('/artikel/'.$article->slug) }}
                    </p>
                    <p class="mt-0.5 text-sm font-semibold text-indigo-700 dark:text-indigo-400 line-clamp-1">
                        {{ $article->meta_title ?: $article->title }}
                    </p>
                    <p class="mt-1 text-xs text-slate-600 dark:text-slate-400 line-clamp-3">
                        {{ $article->meta_description ?: ($article->excerpt ?: \Illuminate\Support\Str::limit(strip_tags($renderedHtml), 160)) }}
                    </p>
                </div>
            </x-card>

            <x-card title="Hak Akses Anda" subtitle="Ringkasan izin pada artikel ini.">
                <div class="flex flex-wrap gap-1.5">
                    <x-badge variant="success">Baca Detail</x-badge>
                    @if ($canUpdate)
                        <x-badge variant="accent">Edit</x-badge>
                    @elseif ($isLockedPublishedForCreator)
                        <x-badge variant="neutral">Edit &amp; Hapus Terkunci (Terbit)</x-badge>
                    @endif
                    @if ($canRequestEdit)
                        <x-badge variant="warning">
                            {{ implode(' / ', array_filter([
                                $canRequestEditType ? 'Ajukan Edit' : null,
                                $canRequestUnpublishType ? 'Unpublish' : null,
                                $canRequestDeleteType ? 'Hapus' : null,
                            ])) }}
                        </x-badge>
                    @endif
                    @if ($canReviewEditRequest)
                        <x-badge variant="warning">{{ $requestType->reviewLabel() }}</x-badge>
                    @endif
                    @if ($canRequestPublish)
                        <x-badge variant="warning">Ajukan Publish</x-badge>
                    @endif
                    @if ($canPublish)
                        <x-badge variant="success">Publish Langsung</x-badge>
                    @endif
                    @if ($canDelete)
                        <x-badge variant="danger">Hapus</x-badge>
                    @endif
                </div>
            </x-card>
        </div>
    </div>

    @include('livewire.admin.articles._edit-request-modals')
</div>
