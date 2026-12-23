@php
    $isEdit = ($formMode ?? 'create') === 'edit';
    $formId = $isEdit ? 'article-edit-form' : 'article-create-form';
    $submitLabel = $isEdit ? 'Simpan Perubahan' : 'Simpan sebagai Draft';
    $submitNote = $isEdit
        ? 'Perubahan artikel akan dicatat di log aktivitas.'
        : 'Artikel tersimpan sebagai draft dengan dukungan soft delete.';
@endphp

<div
    class="flex flex-col gap-6"
    x-data="window.articleEditor($wire)"
    x-on:article-insert-markdown.window="insertImagePayload($event.detail)"
    x-on:article-reset-editor.window="resetEditor()"
    x-on:keydown.escape.window="if ($wire.showInlineImageModal) { $wire.closeInlineImageModal(); }"
>
    {{-- Page header strip --}}
    <div class="ui-surface flex flex-col gap-4 rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-5 shadow-sm lg:flex-row lg:items-center lg:justify-between">
        <div class="min-w-0">
            @if (auth()->user()?->can(\App\Enums\UserPermission::ViewArticles->value))
                <a
                    href="{{ $isEdit ? route('admin.articles.show', ['article' => $article->id]) : route('admin.articles.index') }}"
                    wire:navigate
                    class="inline-flex items-center gap-1.5 text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline mb-2"
                >
                    <span aria-hidden="true">&larr;</span>
                    {{ $isEdit ? 'Kembali ke Detail Artikel' : 'Kembali ke Berita & Artikel' }}
                </a>
            @endif
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl font-semibold ui-text-main text-slate-900 dark:text-slate-100">
                    {{ $isEdit ? 'Edit Artikel' : 'Tulis Artikel Baru' }}
                </h1>
                @if ($isEdit)
                    <x-badge :variant="$article->status->badgeVariant()">{{ $article->status->label() }}</x-badge>
                @else
                    <x-badge variant="neutral">Draft</x-badge>
                @endif
                <span class="ui-subtle inline-flex items-center gap-1.5 rounded-full border border-slate-300/80 dark:border-slate-700 bg-slate-200/70 dark:bg-slate-800 px-2.5 py-0.5 text-xs font-medium text-slate-700 dark:text-slate-300">
                    <span>{{ number_format($wordCount) }} kata</span>
                    <span aria-hidden="true">•</span>
                    <span>~{{ $readingTime }} mnt baca</span>
                </span>
            </div>
            <p class="mt-1 text-sm ui-muted text-slate-600 dark:text-slate-400">
                {{ $isEdit
                    ? 'Perbarui konten, kategori, gambar sampul, tag, atau metadata SEO artikel.'
                    : 'Susun artikel baru beserta kategori, gambar sampul, tag, dan metadata SEO. Artikel akan tersimpan sebagai draft.' }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            @if (! $isEdit)
                <x-button
                    type="button"
                    variant="secondary"
                    data-confirm-title="Kosongkan formulir?"
                    data-confirm-text="Seluruh isian artikel yang belum disimpan akan dihapus."
                    data-confirm-button="Ya, Kosongkan"
                    x-on:click="window.confirmAction({ title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, confirmText: $el.dataset.confirmButton, confirmColor: '#dc2626' }).then((ok) => { if (ok) $wire.resetForm(); })"
                >
                    Reset Form
                </x-button>
            @else
                <a
                    href="{{ route('admin.articles.index') }}"
                    wire:navigate
                    class="ui-btn-secondary inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-200/80 dark:bg-slate-800 px-4 py-2.5 text-sm font-medium text-slate-800 dark:text-slate-100 hover:bg-slate-300/70 dark:hover:bg-slate-700 transition cursor-pointer"
                >
                    Daftar Artikel
                </a>
            @endif

            <x-button
                type="submit"
                :form="$formId"
                variant="primary"
                loadingTarget="save"
            >
                <x-admin.icon name="check" class="w-4 h-4" />
                {{ $submitLabel }}
            </x-button>
        </div>
    </div>

    {{-- Feedback banners --}}
    @if ($statusMessage !== '')
        <x-alert type="success" :message="$statusMessage" />
    @endif

    @if ($errorMessage !== '')
        <x-alert type="error" :message="$errorMessage" />
    @endif

    @if (! $isEdit && isset($lastCreatedArticle) && $lastCreatedArticle !== null)
        <div
            class="ui-subtle rounded-xl border border-emerald-300 dark:border-emerald-800 bg-emerald-50/90 dark:bg-emerald-950/30 p-4 text-sm text-emerald-900 dark:text-emerald-200"
            role="status"
        >
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="font-semibold">
                        Draft tersimpan: {{ $lastCreatedArticle['title'] }}
                    </p>
                    <p class="mt-0.5 text-xs text-emerald-800/80 dark:text-emerald-300/90">
                        URL: <code class="font-mono">/artikel/{{ $lastCreatedArticle['slug'] }}</code>
                        • ~{{ $lastCreatedArticle['reading_time_minutes'] }} mnt baca
                        • {{ count($lastCreatedArticle['categories']) }} kategori ({{ implode(', ', $lastCreatedArticle['categories']) }})
                        @if ($lastCreatedArticle['tags_count'] > 0)
                            • {{ $lastCreatedArticle['tags_count'] }} tag
                        @endif
                        @if ($lastCreatedArticle['has_image'])
                            • dengan gambar sampul
                        @endif
                    </p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    @if (auth()->user()?->can(\App\Enums\UserPermission::ViewArticles->value))
                        <a
                            href="{{ route('admin.articles.show', ['article' => $lastCreatedArticle['id']]) }}"
                            wire:navigate
                            class="inline-flex items-center gap-1 rounded-lg border border-emerald-400/70 dark:border-emerald-700 bg-emerald-100 dark:bg-emerald-900/50 px-3 py-1 text-xs font-semibold text-emerald-800 dark:text-emerald-200 hover:bg-emerald-200/80 dark:hover:bg-emerald-900 transition"
                        >
                            <x-admin.icon name="eye" class="w-3.5 h-3.5" />
                            Lihat Detail
                        </a>
                    @endif
                    <x-badge variant="success">Draft #{{ $lastCreatedArticle['id'] }}</x-badge>
                </div>
            </div>
        </div>
    @endif

    {{-- Main 2-column form --}}
    <form
        id="{{ $formId }}"
        wire:submit="save"
        novalidate
        class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start"
    >
        {{-- Left / Primary column --}}
        <div class="xl:col-span-8 flex flex-col gap-6 min-w-0">
            <x-card
                title="Konten Utama"
                subtitle="Lengkapi judul, slug URL, ringkasan singkat, dan isi lengkap artikel."
            >
                <div class="flex flex-col gap-5">
                    {{-- Title --}}
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="article-title" class="block text-sm font-medium text-slate-700 dark:text-zinc-200">
                                Judul Artikel
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>
                            <span class="text-xs ui-muted text-slate-500 dark:text-slate-400">
                                {{ mb_strlen($title) }}/200
                            </span>
                        </div>
                        <x-input
                            id="article-title"
                            name="title"
                            type="text"
                            maxlength="200"
                            wire:model.live.debounce.300ms="title"
                            placeholder="Contoh: Inovasi Kecerdasan Buatan di Lingkungan Kampus 2026"
                            required
                        />
                    </div>

                    {{-- Slug with live URL preview & availability --}}
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                            <label for="article-slug" class="block text-sm font-medium text-slate-700 dark:text-zinc-200">
                                Slug URL
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>

                            <div class="flex items-center gap-2 text-xs">
                                @if ($slug !== '')
                                    @if ($slugAvailable === true)
                                        <span class="inline-flex items-center gap-1 font-medium text-emerald-700 dark:text-emerald-400">
                                            <x-admin.icon name="check" class="w-3.5 h-3.5" />
                                            Tersedia
                                        </span>
                                    @elseif ($slugAvailable === false)
                                        <span class="inline-flex items-center gap-1 font-medium text-red-600 dark:text-red-400">
                                            <x-admin.icon name="ban" class="w-3.5 h-3.5" />
                                            Sudah digunakan
                                        </span>
                                    @endif
                                @endif

                                @if ($slugManuallyEdited)
                                    <button
                                        type="button"
                                        wire:click="resetAutoSlug"
                                        class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium cursor-pointer"
                                    >
                                        Ikuti judul
                                    </button>
                                @endif
                            </div>
                        </div>

                        <div class="flex items-stretch rounded-lg border border-slate-300 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-950 overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500">
                            <span class="ui-subtle inline-flex items-center px-3 text-xs font-mono text-slate-600 dark:text-slate-400 border-r border-slate-300 dark:border-slate-700 bg-slate-200/70 dark:bg-slate-800/80 select-none shrink-0">
                                /artikel/
                            </span>
                            <input
                                id="article-slug"
                                name="slug"
                                type="text"
                                maxlength="220"
                                wire:model.live.debounce.400ms="slug"
                                placeholder="otomatis-dari-judul-artikel"
                                class="w-full bg-transparent px-3 py-2 text-sm font-mono text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:outline-none"
                            >
                        </div>

                        <p class="mt-1.5 text-xs ui-muted text-slate-500 dark:text-slate-400">
                            Slug dibuat otomatis dari judul. Anda dapat menyesuaikannya manual agar ringkas dan ramah mesin pencari.
                        </p>

                        @error('slug')
                            <p class="ui-error-text mt-1.5 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Excerpt --}}
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="article-excerpt" class="block text-sm font-medium text-slate-700 dark:text-zinc-200">
                                Ringkasan (Lead)
                            </label>
                            <span class="text-xs ui-muted text-slate-500 dark:text-slate-400">
                                {{ mb_strlen($excerpt) }}/500
                            </span>
                        </div>
                        <x-textarea
                            id="article-excerpt"
                            name="excerpt"
                            rows="3"
                            maxlength="500"
                            wire:model.live.debounce.300ms="excerpt"
                            placeholder="Ringkasan singkat 1–2 kalimat yang tampil pada kartu berita dan pratinjau pencarian."
                        />
                    </div>

                    {{-- Visual / Markdown Editor with Safe Preview tab --}}
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <label for="article-content" class="block text-sm font-medium text-slate-700 dark:text-zinc-200">
                                Isi Artikel
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>

                            <div role="tablist" aria-label="Mode editor artikel" class="ui-subtle inline-flex rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-200/70 dark:bg-slate-800 p-0.5">
                                <button
                                    type="button"
                                    role="tab"
                                    x-bind:aria-selected="tab === 'visual' ? 'true' : 'false'"
                                    x-on:click="switchTab('visual')"
                                    x-bind:class="tab === 'visual' ? 'bg-[#f8fafc] dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-100'"
                                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1 text-xs font-medium transition cursor-pointer"
                                >
                                    <x-admin.icon name="image" class="w-3.5 h-3.5" />
                                    Visual
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    x-bind:aria-selected="tab === 'markdown' ? 'true' : 'false'"
                                    x-on:click="switchTab('markdown')"
                                    x-bind:class="tab === 'markdown' ? 'bg-[#f8fafc] dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-100'"
                                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1 text-xs font-medium transition cursor-pointer"
                                >
                                    <x-admin.icon name="pencil" class="w-3.5 h-3.5" />
                                    Markdown
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    x-bind:aria-selected="tab === 'preview' ? 'true' : 'false'"
                                    x-on:click="switchTab('preview')"
                                    x-bind:class="tab === 'preview' ? 'bg-[#f8fafc] dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-100'"
                                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1 text-xs font-medium transition cursor-pointer"
                                >
                                    <x-admin.icon name="eye" class="w-3.5 h-3.5" />
                                    Pratinjau
                                </button>
                            </div>
                        </div>

                        <div class="rounded-lg border border-slate-300 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-950 overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500">
                            {{-- Formatting toolbar (shared by Visual & Markdown) --}}
                            <div
                                x-show="tab !== 'preview'"
                                class="flex flex-wrap items-center gap-1 border-b border-slate-300/90 dark:border-slate-800 bg-slate-200/70 dark:bg-slate-900 px-2.5 py-1.5"
                            >
                                <button type="button" x-on:click="applyFormat('h2')" title="Subjudul (H2)" aria-label="Sisipkan subjudul H2" class="rounded px-2 py-1 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-300/80 dark:hover:bg-slate-800 cursor-pointer">H2</button>
                                <button type="button" x-on:click="applyFormat('h3')" title="Subbagian (H3)" aria-label="Sisipkan subbagian H3" class="rounded px-2 py-1 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-300/80 dark:hover:bg-slate-800 cursor-pointer">H3</button>
                                <span class="mx-1 h-4 w-px bg-slate-300 dark:bg-slate-700" aria-hidden="true"></span>
                                <button type="button" x-on:click="applyFormat('bold')" title="Tebal" aria-label="Format tebal" class="rounded px-2 py-1 text-xs font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-300/80 dark:hover:bg-slate-800 cursor-pointer">B</button>
                                <button type="button" x-on:click="applyFormat('italic')" title="Miring" aria-label="Format miring" class="rounded px-2 py-1 text-xs italic font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-300/80 dark:hover:bg-slate-800 cursor-pointer">I</button>
                                <span class="mx-1 h-4 w-px bg-slate-300 dark:bg-slate-700" aria-hidden="true"></span>
                                <button type="button" x-on:click="applyFormat('ul')" title="Daftar poin" aria-label="Sisipkan daftar poin" class="rounded px-2 py-1 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-300/80 dark:hover:bg-slate-800 cursor-pointer">• List</button>
                                <button type="button" x-on:click="applyFormat('ol')" title="Daftar bernomor" aria-label="Sisipkan daftar bernomor" class="rounded px-2 py-1 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-300/80 dark:hover:bg-slate-800 cursor-pointer">1. List</button>
                                <button type="button" x-on:click="applyFormat('quote')" title="Kutipan" aria-label="Sisipkan kutipan" class="rounded px-2 py-1 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-300/80 dark:hover:bg-slate-800 cursor-pointer">“ Kutipan</button>
                                <button type="button" x-on:click="applyFormat('code')" title="Kode inline" aria-label="Sisipkan kode inline" class="rounded px-2 py-1 text-xs font-mono text-slate-700 dark:text-slate-200 hover:bg-slate-300/80 dark:hover:bg-slate-800 cursor-pointer">&lt;/&gt;</button>
                                <button type="button" x-on:click="applyFormat('link')" title="Tautan" aria-label="Sisipkan tautan" class="rounded px-2 py-1 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-300/80 dark:hover:bg-slate-800 cursor-pointer">Link</button>
                                <button type="button" x-on:click="applyFormat('hr')" title="Garis pemisah" aria-label="Sisipkan garis pemisah" class="rounded px-2 py-1 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-300/80 dark:hover:bg-slate-800 cursor-pointer">— Garis</button>
                                <span class="mx-1 h-4 w-px bg-slate-300 dark:bg-slate-700" aria-hidden="true"></span>
                                <button type="button" x-on:click="openInlineImagePicker()" title="Sisipkan gambar ke konten" aria-label="Sisipkan gambar ke konten" class="inline-flex items-center gap-1 rounded px-2 py-1 text-xs font-medium text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-950/60 cursor-pointer">
                                    <x-admin.icon name="image" class="w-3.5 h-3.5" />
                                    <span>Gambar</span>
                                </button>
                            </div>

                            {{-- Visual mode (shows images live right inside the editor) --}}
                            <div x-show="tab === 'visual'" class="relative" wire:ignore>
                                <div
                                    x-show="isEmpty"
                                    class="pointer-events-none absolute top-3 left-4 right-4 text-sm text-slate-400 dark:text-slate-500"
                                >
                                    Tulis isi artikel di sini... Klik tombol Gambar pada toolbar untuk menyisipkan foto langsung di dalam artikel.
                                </div>
                                <div
                                    x-ref="visualEditor"
                                    contenteditable="true"
                                    role="textbox"
                                    aria-multiline="true"
                                    aria-label="Editor visual isi artikel"
                                    x-on:input="handleVisualInput()"
                                    x-on:blur="flushVisualSync()"
                                    x-on:paste="handleVisualPaste($event)"
                                    class="article-visual-editor min-h-[24rem] px-4 py-3 text-sm leading-relaxed ui-text-main text-slate-900 dark:text-slate-100"
                                ></div>
                            </div>

                            {{-- Raw Markdown mode --}}
                            <div x-show="tab === 'markdown'" x-cloak>
                                <textarea
                                    id="article-content"
                                    name="content"
                                    x-ref="contentEditor"
                                    rows="16"
                                    required
                                    wire:model.live.debounce.350ms="content"
                                    placeholder="Tulis isi artikel di sini... Mendukung format Markdown ringan seperti ## Subjudul, **tebal**, *miring*, daftar poin, kutipan, tautan, dan gambar."
                                    class="ui-input block w-full resize-y bg-transparent px-4 py-3 text-sm font-mono leading-relaxed text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:outline-none"
                                ></textarea>
                            </div>

                            {{-- Safe Server-rendered Preview mode --}}
                            <div x-show="tab === 'preview'" x-cloak class="min-h-[24rem] px-5 py-4 text-sm leading-relaxed ui-text-main text-slate-800 dark:text-slate-200">
                                @if ($previewHtml !== '')
                                    <div class="space-y-3 [&_h1]:text-2xl [&_h1]:font-bold [&_h1]:mt-4 [&_h1]:mb-2 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:mt-5 [&_h2]:mb-2 [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:mt-4 [&_h3]:mb-1.5 [&_ul]:list-disc [&_ul]:pl-6 [&_ul]:space-y-1 [&_ol]:list-decimal [&_ol]:pl-6 [&_ol]:space-y-1 [&_blockquote]:border-l-4 [&_blockquote]:border-indigo-500 [&_blockquote]:pl-4 [&_blockquote]:italic [&_blockquote]:text-slate-600 dark:[&_blockquote]:text-slate-400 [&_code]:rounded [&_code]:bg-slate-200 dark:[&_code]:bg-slate-800 [&_code]:px-1.5 [&_code]:py-0.5 [&_code]:font-mono [&_code]:text-xs [&_pre]:rounded-lg [&_pre]:bg-slate-900 [&_pre]:text-slate-100 [&_pre]:p-3 [&_pre]:overflow-x-auto [&_a]:text-indigo-600 dark:[&_a]:text-indigo-400 [&_a]:underline [&_hr]:border-slate-300 dark:[&_hr]:border-slate-700 [&_hr]:my-4 [&_img]:max-w-full [&_img]:h-auto [&_img]:rounded-lg [&_img]:my-4 [&_img]:border [&_img]:border-slate-300 dark:[&_img]:border-slate-700">
                                        {!! $previewHtml !!}
                                    </div>
                                @else
                                    <p class="text-sm italic ui-muted text-slate-500 dark:text-slate-400">
                                        Belum ada isi artikel untuk dipratinjau. Kembali ke tab <strong>Visual</strong> atau <strong>Markdown</strong> untuk mulai menyusun konten.
                                    </p>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-300/90 dark:border-slate-800 bg-slate-200/50 dark:bg-slate-900/70 px-3.5 py-2 text-xs ui-muted text-slate-600 dark:text-slate-400">
                                <span>
                                    @if (count($uploadedInlineImages) > 0)
                                        {{ count($uploadedInlineImages) }} gambar tersimpan di storage server (bukan database). Gunakan <strong>Hapus Gambar</strong> atau otomatis dibersihkan saat disimpan.
                                    @else
                                        Gambar disimpan di storage server (bukan database). Paste otomatis disaring sebagai teks polos.
                                    @endif
                                </span>
                                <span class="font-medium text-slate-700 dark:text-slate-300">
                                    {{ number_format($wordCount) }} kata • {{ number_format(mb_strlen($content)) }} karakter • ~{{ $readingTime }} mnt baca
                                </span>
                            </div>
                        </div>

                        @error('content')
                            <p class="ui-error-text mt-1.5 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </x-card>

            {{-- SEO Card --}}
            <x-card
                title="Optimasi SEO (Opsional)"
                subtitle="Sesuaikan judul dan deskripsi yang tampil pada mesin pencari. Jika kosong, akan mengambil dari judul dan ringkasan artikel."
            >
                <div class="flex flex-col gap-4">
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="article-meta-title" class="block text-sm font-medium text-slate-700 dark:text-zinc-200">
                                Meta Title
                            </label>
                            <span class="text-xs {{ mb_strlen($metaTitle) > 60 ? 'text-amber-600 dark:text-amber-400 font-medium' : 'ui-muted text-slate-500 dark:text-slate-400' }}">
                                {{ mb_strlen($metaTitle) }}/60 (maks 160)
                            </span>
                        </div>
                        <x-input
                            id="article-meta-title"
                            name="metaTitle"
                            type="text"
                            maxlength="160"
                            wire:model.live.debounce.300ms="metaTitle"
                            placeholder="Kosongkan untuk memakai judul artikel utama"
                        />
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="article-meta-description" class="block text-sm font-medium text-slate-700 dark:text-zinc-200">
                                Meta Description
                            </label>
                            <span class="text-xs {{ mb_strlen($metaDescription) > 160 ? 'text-amber-600 dark:text-amber-400 font-medium' : 'ui-muted text-slate-500 dark:text-slate-400' }}">
                                {{ mb_strlen($metaDescription) }}/160 (maks 320)
                            </span>
                        </div>
                        <x-textarea
                            id="article-meta-description"
                            name="metaDescription"
                            rows="2"
                            maxlength="320"
                            wire:model.live.debounce.300ms="metaDescription"
                            placeholder="Deskripsi singkat yang menarik pembaca di hasil pencarian."
                        />
                    </div>

                    {{-- Live SERP preview --}}
                    <div class="ui-subtle rounded-lg border border-slate-300/80 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-950/70 p-4">
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-400">
                            Pratinjau Hasil Pencarian
                        </p>
                        <p class="text-xs text-slate-600 dark:text-slate-400 truncate">
                            {{ url('/artikel') }}/{{ $slug !== '' ? $slug : 'slug-artikel' }}
                        </p>
                        <p class="mt-0.5 text-base font-medium text-indigo-700 dark:text-indigo-400 leading-snug line-clamp-1">
                            {{ $seoTitlePreview }}
                        </p>
                        <p class="mt-1 text-xs text-slate-600 dark:text-slate-400 leading-relaxed line-clamp-2">
                            {{ $seoDescriptionPreview }}
                        </p>
                    </div>
                </div>
            </x-card>
        </div>

        {{-- Right / Side column --}}
        <div class="xl:col-span-4 flex flex-col gap-6 min-w-0">
            {{-- Categories Card (multi-select) --}}
            <x-card
                title="Kategori Artikel"
                subtitle="Satu artikel dapat memiliki lebih dari satu kategori aktif."
            >
                <x-slot:actions>
                    <x-badge variant="{{ count($selectedCategoryIds) > 0 ? 'accent' : 'neutral' }}">
                        {{ count($selectedCategoryIds) }} dipilih
                    </x-badge>
                </x-slot:actions>

                @if ($allCategoriesCount === 0)
                    <div class="rounded-lg border border-amber-300 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/30 p-3.5 text-xs text-amber-900 dark:text-amber-200">
                        <p class="font-medium">Belum ada kategori aktif tersedia.</p>
                        <p class="mt-1 text-amber-800/90 dark:text-amber-300/80">
                            Aktifkan atau tambahkan minimal satu kategori sebelum menyimpan artikel.
                        </p>
                        @if ($canViewCategories)
                            <a
                                href="{{ route('admin.categories.index') }}"
                                wire:navigate
                                class="mt-2 inline-flex items-center gap-1 font-semibold underline hover:no-underline"
                            >
                                Kelola Kategori Artikel
                            </a>
                        @endif
                    </div>
                @else
                    <div class="flex flex-col gap-3">
                        <div class="flex items-center gap-2">
                            <div class="min-w-0 flex-1">
                                <x-input
                                    name="categorySearch"
                                    type="search"
                                    aria-label="Cari kategori artikel"
                                    wire:model.live.debounce.200ms="categorySearch"
                                    placeholder="Cari kategori..."
                                />
                            </div>
                        </div>

                        <div class="flex items-center justify-between text-xs">
                            <button
                                type="button"
                                wire:click="selectAllVisibleCategories"
                                class="font-medium text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer"
                            >
                                Pilih Semua
                            </button>
                            @if (count($selectedCategoryIds) > 0)
                                <button
                                    type="button"
                                    wire:click="clearSelectedCategories"
                                    class="font-medium text-slate-600 dark:text-slate-400 hover:text-red-600 dark:hover:text-red-400 hover:underline cursor-pointer"
                                >
                                    Kosongkan
                                </button>
                            @endif
                        </div>

                        <div class="flex max-h-60 flex-col gap-2 overflow-y-auto pr-1">
                            @forelse ($categories as $category)
                                <x-checkbox
                                    wire:key="article-category-{{ $category->id }}"
                                    name="selectedCategoryIds[]"
                                    :value="(string) $category->id"
                                    :label="$category->name"
                                    :description="$category->description ?: '/'.$category->slug"
                                    wire:model.live="selectedCategoryIds"
                                />
                            @empty
                                <p class="py-3 text-center text-xs ui-muted text-slate-500 dark:text-slate-400">
                                    Tidak ada kategori yang cocok dengan "{{ $categorySearch }}".
                                </p>
                            @endforelse
                        </div>
                    </div>
                @endif

                @error('selectedCategoryIds')
                    <p class="ui-error-text mt-2 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                @enderror
                @error('selectedCategoryIds.*')
                    <p class="ui-error-text mt-2 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                @enderror
            </x-card>

            {{-- Featured Image Card --}}
            <x-card
                title="Gambar Sampul"
                subtitle="Thumbnail utama artikel (PNG, JPG, JPEG, atau WEBP, maks 2 MB)."
            >
                <div class="flex flex-col gap-4">
                    <div class="relative aspect-video w-full overflow-hidden rounded-lg border-2 border-dashed border-slate-300 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-950 flex items-center justify-center">
                        @if ($imagePreviewUrl)
                            <img
                                src="{{ $imagePreviewUrl }}"
                                alt="{{ $featuredImageAlt ?: 'Pratinjau gambar sampul artikel' }}"
                                class="h-full w-full object-cover"
                            >
                        @else
                            <div class="flex flex-col items-center gap-1.5 px-4 text-center ui-muted text-slate-500 dark:text-slate-400">
                                <x-admin.icon name="image" class="w-8 h-8 opacity-70" />
                                <p class="text-xs font-medium">Rasio disarankan 16:9</p>
                                <p class="text-[11px]">Belum ada gambar dipilih</p>
                            </div>
                        @endif

                        <div
                            wire:loading
                            wire:target="featuredImage"
                            class="absolute inset-0 flex items-center justify-center bg-slate-950/60 text-xs font-medium text-slate-50"
                        >
                            Mengunggah gambar...
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <label
                            for="article-featured-image"
                            class="ui-btn-secondary inline-flex items-center gap-2 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-200/80 dark:bg-slate-800 px-3.5 py-2 text-xs font-medium text-slate-800 dark:text-slate-100 hover:bg-slate-300/70 dark:hover:bg-slate-700 transition cursor-pointer"
                        >
                            <x-admin.icon name="upload" class="w-4 h-4" />
                            <span>{{ $featuredImage ? 'Ganti Gambar' : 'Pilih Gambar' }}</span>
                            <input
                                id="article-featured-image"
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                wire:model="featuredImage"
                                class="sr-only"
                            >
                        </label>

                        @if ($featuredImage || $hasExistingCover)
                            <x-button
                                type="button"
                                variant="danger"
                                wire:click="removeFeaturedImage"
                                class="!px-3 !py-2 !text-xs"
                            >
                                {{ $featuredImage ? 'Batalkan' : 'Hapus Sampul' }}
                            </x-button>
                        @elseif ($removeExistingCover)
                            <x-button
                                type="button"
                                variant="secondary"
                                wire:click="keepExistingCover"
                                class="!px-3 !py-2 !text-xs"
                            >
                                Pertahankan Sampul Lama
                            </x-button>
                        @endif
                    </div>

                    @error('featuredImage')
                        <p class="ui-error-text text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                    @enderror

                    <x-input
                        id="article-featured-image-alt"
                        name="featuredImageAlt"
                        type="text"
                        maxlength="200"
                        label="Alt Text Gambar"
                        wire:model="featuredImageAlt"
                        placeholder="Deskripsi singkat gambar untuk aksesibilitas"
                    />

                    <x-input
                        id="article-featured-image-caption"
                        name="featuredImageCaption"
                        type="text"
                        maxlength="255"
                        label="Caption / Kredit Foto"
                        wire:model="featuredImageCaption"
                        placeholder="Contoh: Dokumentasi Tim Redaksi"
                    />
                </div>
            </x-card>

            {{-- Tags & Settings Card --}}
            <x-card
                title="Tag & Pengaturan"
                subtitle="Tambahkan kata kunci topik serta preferensi tampilan artikel."
            >
                <div class="flex flex-col gap-4">
                    {{-- Tags --}}
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="article-tag-input" class="block text-sm font-medium text-slate-700 dark:text-zinc-200">
                                Tag Artikel
                            </label>
                            <span class="text-xs ui-muted text-slate-500 dark:text-slate-400">
                                {{ count($tags) }}/{{ $maxTags }}
                            </span>
                        </div>

                        <div class="flex items-center gap-2">
                            <input
                                id="article-tag-input"
                                type="text"
                                wire:model="tagInput"
                                x-on:keydown.enter.prevent="$wire.addTag()"
                                x-on:keydown.comma.prevent="$wire.addTag()"
                                placeholder="Ketik tag lalu tekan Enter..."
                                class="ui-input min-w-0 flex-1 rounded-lg border border-slate-300 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-950 px-3 py-2 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            >
                            <x-button
                                type="button"
                                variant="secondary"
                                wire:click="addTag"
                                class="!px-3 !py-2 !text-xs shrink-0"
                            >
                                Tambah
                            </x-button>
                        </div>

                        @error('tagInput')
                            <p class="ui-error-text mt-1.5 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                        @enderror

                        @if ($tags !== [])
                            <div class="mt-2.5 flex flex-wrap gap-1.5">
                                @foreach ($tags as $index => $tag)
                                    <span
                                        wire:key="article-tag-{{ $index }}-{{ $tag }}"
                                        class="ui-subtle inline-flex items-center gap-1.5 rounded-full border border-indigo-200 dark:border-indigo-800 bg-indigo-100 dark:bg-indigo-950/60 px-2.5 py-1 text-xs font-medium text-indigo-700 dark:text-indigo-300"
                                    >
                                        <span>#{{ $tag }}</span>
                                        <button
                                            type="button"
                                            wire:click="removeTag({{ $index }})"
                                            aria-label="Hapus tag {{ $tag }}"
                                            class="rounded-full p-0.5 hover:bg-indigo-200 dark:hover:bg-indigo-900 transition cursor-pointer"
                                        >
                                            <x-admin.icon name="close" class="w-3 h-3" />
                                        </button>
                                    </span>
                                @endforeach
                            </div>
                        @else
                            <p class="mt-1.5 text-xs ui-muted text-slate-500 dark:text-slate-400">
                                Pisahkan dengan Enter atau koma. Maksimal {{ $maxTags }} tag.
                            </p>
                        @endif
                    </div>

                    <div class="border-t border-slate-300/80 dark:border-slate-800 pt-4 flex flex-col gap-2.5">
                        <x-checkbox
                            id="article-is-featured"
                            name="isFeatured"
                            label="Artikel Unggulan (Headline)"
                            description="Tandai agar dapat diprioritaskan pada sorotan utama portal."
                            wire:model="isFeatured"
                        />

                        <x-checkbox
                            id="article-allow-comments"
                            name="allowComments"
                            label="Izinkan Komentar"
                            description="Aktifkan diskusi pembaca ketika artikel diterbitkan."
                            wire:model="allowComments"
                        />
                    </div>
                </div>
            </x-card>

            {{-- Editorial Readiness Checklist --}}
            <x-card
                title="Kesiapan Artikel"
                subtitle="Indikator kelengkapan sebelum artikel disimpan atau diterbitkan."
            >
                <x-slot:actions>
                    <x-badge variant="{{ $readinessPercent === 100 ? 'success' : 'accent' }}">
                        {{ $readinessPercent }}%
                    </x-badge>
                </x-slot:actions>

                <div
                    role="progressbar"
                    aria-valuenow="{{ $readinessPercent }}"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-label="Persentase kesiapan artikel"
                    class="mb-4 h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"
                >
                    <div
                        class="h-full rounded-full transition-all duration-300 {{ $readinessPercent === 100 ? 'bg-emerald-500' : 'bg-indigo-600 dark:bg-indigo-500' }}"
                        style="width: {{ $readinessPercent }}%"
                    ></div>
                </div>

                <ul class="flex flex-col gap-2 text-xs">
                    @foreach ($readinessItems as $item)
                        <li class="flex items-center justify-between gap-2">
                            <span class="flex items-center gap-2 {{ $item['done'] ? 'text-slate-900 dark:text-slate-100 font-medium' : 'ui-muted text-slate-600 dark:text-slate-400' }}">
                                <span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full {{ $item['done'] ? 'bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300' : 'bg-slate-200 dark:bg-slate-800 text-slate-400 dark:text-slate-500' }}">
                                    @if ($item['done'])
                                        <x-admin.icon name="check" class="w-3 h-3" />
                                    @else
                                        <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
                                    @endif
                                </span>
                                <span>{{ $item['label'] }}</span>
                            </span>

                            @if ($item['required'])
                                <span class="text-[10px] font-semibold uppercase tracking-wide {{ $item['done'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-500 dark:text-red-400' }}">
                                    Wajib
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>

                <div class="mt-5 pt-4 border-t border-slate-300/80 dark:border-slate-800 flex flex-col gap-2">
                    <x-button
                        type="submit"
                        variant="primary"
                        loadingTarget="save"
                        class="w-full"
                    >
                        <x-admin.icon name="check" class="w-4 h-4" />
                        {{ $submitLabel }}
                    </x-button>
                    <p class="text-[11px] text-center ui-muted text-slate-500 dark:text-slate-400">
                        {{ $submitNote }}
                    </p>
                </div>
            </x-card>
        </div>
    </form>

    {{-- Modal: Insert Safe Inline Content Image --}}
    @if ($showInlineImageModal)
        <x-modal
            id="inline-image-modal"
            title="Sisipkan Gambar ke Konten"
            subtitle="Gambar disimpan sebagai berkas di storage server (bukan di database) dan divalidasi ketat."
            maxWidth="max-w-lg"
            closeAction="closeInlineImageModal"
        >
            <div class="flex flex-col gap-4">
                <div class="relative aspect-video w-full overflow-hidden rounded-lg border-2 border-dashed border-slate-300 dark:border-slate-600 bg-[#e9eef5] dark:bg-slate-900 flex items-center justify-center">
                    @if ($inlineImagePreviewUrl)
                        <img
                            src="{{ $inlineImagePreviewUrl }}"
                            alt="{{ $inlineImageAlt ?: 'Pratinjau gambar konten' }}"
                            class="h-full w-full object-contain"
                        >
                    @else
                        <div class="flex flex-col items-center gap-1.5 px-4 text-center ui-muted text-slate-500 dark:text-slate-400">
                            <x-admin.icon name="image" class="w-8 h-8 opacity-70" />
                            <p class="text-xs font-medium">PNG, JPG, JPEG, atau WEBP (maks 2 MB)</p>
                            <p class="text-[11px]">SVG ditolak demi keamanan dari skrip berbahaya.</p>
                        </div>
                    @endif

                    <div
                        wire:loading
                        wire:target="inlineImageFile"
                        class="absolute inset-0 flex items-center justify-center bg-slate-950/60 text-xs font-medium text-slate-50"
                    >
                        Memproses berkas...
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <label
                        for="article-inline-image-file"
                        class="ui-btn-secondary inline-flex items-center gap-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-slate-200/80 dark:bg-slate-700 px-3.5 py-2 text-xs font-medium text-slate-800 dark:text-slate-100 hover:bg-slate-300/70 dark:hover:bg-slate-600 transition cursor-pointer"
                    >
                        <x-admin.icon name="upload" class="w-4 h-4" />
                        <span>{{ $inlineImageFile ? 'Ganti Gambar' : 'Pilih Gambar' }}</span>
                        <input
                            id="article-inline-image-file"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            wire:model="inlineImageFile"
                            class="sr-only"
                        >
                    </label>
                    <span class="text-[11px] ui-muted text-slate-500 dark:text-slate-400">
                        Hanya tautan referensi aman yang masuk ke teks artikel.
                    </span>
                </div>

                @error('inlineImageFile')
                    <p class="ui-error-text text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                @enderror

                <x-input
                    id="article-inline-image-alt"
                    name="inlineImageAlt"
                    type="text"
                    maxlength="160"
                    label="Teks Alternatif (Alt Text)"
                    wire:model="inlineImageAlt"
                    placeholder="Contoh: Suasana seminar teknologi di aula utama"
                    hint="Membantu aksesibilitas pembaca dan SEO gambar."
                />
            </div>

            <x-slot:footer>
                <x-button type="button" variant="secondary" wire:click="closeInlineImageModal">
                    Batal
                </x-button>
                <x-button type="button" variant="primary" wire:click="insertInlineImage" loadingTarget="insertInlineImage">
                    <x-admin.icon name="upload" class="w-4 h-4" />
                    Unggah &amp; Sisipkan
                </x-button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
