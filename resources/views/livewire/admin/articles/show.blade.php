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
</div>
