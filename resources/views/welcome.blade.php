@extends('layouts.public')

@php
    $topbarAd = ($adSlots ?? [])['topbar'] ?? null;
    $bannerAd = ($adSlots ?? [])['banner'] ?? null;
    $leftRailAd = ($adSlots ?? [])['left_rail'] ?? null;
    $rightRailTopAd = ($adSlots ?? [])['right_rail_top'] ?? null;
    $rightRailBottomAd = ($adSlots ?? [])['right_rail_bottom'] ?? null;
@endphp

@section('left-rail')@if ($leftRailAd)<x-ad-slot :ad="$leftRailAd" variant="sidebar-vertical" class="xl:min-h-[600px]" />@endif @endsection

@section('content')
    @php
        $description = $siteSettings->description ?: 'Portal berita, artikel, dan informasi terkini pilihan redaksi.';
        $isFiltered = $search !== '' || $activeCategory !== null;
    @endphp

    {{-- Category Tabs (First 10 Active Categories by ID) --}}
    <x-public.category-tabs
        :categories="$categories"
        :active-category="$activeCategory"
        :search="$search"
    />

    {{-- Mobile Top Ad Slot --}}
    @if ($topbarAd)
        <div class="md:hidden">
            <x-ad-slot :ad="$topbarAd" variant="topbar" />
        </div>
    @endif

    {{-- Banner Ad Slot (Below Category Tabs) --}}
    @if ($bannerAd)
        <section aria-label="Banner iklan utama">
            <x-ad-slot :ad="$bannerAd" variant="banner" />
        </section>
    @endif

    {{-- Headline / Berita Utama --}}
    @if ($search === '')
        <section aria-labelledby="headline-section-title">
            <div class="flex flex-wrap items-end justify-between gap-3 mb-3">
                <div>
                    <x-public.section-heading
                        tag="h1"
                        id="headline-section-title"
                        :title="$activeCategory ? 'Berita Utama · '.$activeCategory->name : 'Berita Utama'"
                    />
                    @if ($activeCategory?->description)
                        <p class="mt-1 text-xs sm:text-sm text-slate-600 dark:text-slate-400">
                            {{ $activeCategory->description }}
                        </p>
                    @endif
                </div>

                @if ($activeCategory)
                    <a
                        href="{{ route('home') }}"
                        class="text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline shrink-0"
                    >
                        Lihat semua kategori
                    </a>
                @endif
            </div>

            @if ($headline)
                <x-public.article-card :article="$headline" variant="headline" />
            @else
                <div data-nosnippet class="pub-card rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-8 text-center">
                    <div class="mx-auto mb-3 inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-50 dark:bg-indigo-950/70 text-indigo-600 dark:text-indigo-400">
                        <x-admin.icon name="document" class="w-6 h-6" />
                    </div>
                    <h2 class="text-base sm:text-lg font-semibold text-slate-900 dark:text-slate-100">
                        {{ $activeCategory ? 'Belum ada artikel di kategori '.$activeCategory->name : 'Berita Utama Segera Hadir' }}
                    </h2>
                    <p class="mt-1.5 text-sm text-slate-600 dark:text-slate-400 max-w-lg mx-auto">
                        {{ $activeCategory
                            ? 'Redaksi sedang menyiapkan tulisan terbaru untuk kategori ini. Silakan jelajahi kategori lainnya.'
                            : $description }}
                    </p>
                </div>
            @endif
        </section>
    @endif

    {{-- Core Content Feed --}}
    <section aria-label="Daftar artikel" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-300/80 dark:border-slate-800">
            <x-public.section-heading
                :tag="$search !== '' ? 'h1' : 'h2'"
                :title="$search !== ''
                    ? 'Hasil Pencarian: “'.$search.'”'
                    : ($activeCategory ? 'Artikel '.$activeCategory->name : 'Artikel Terbaru')"
            />

            <div class="flex items-center gap-2 text-xs">
                @if ($articles)
                    <span data-nosnippet class="text-slate-500 dark:text-slate-400">
                        {{ $articles->total() }} artikel
                    </span>
                @endif
                @if ($isFiltered)
                    <a
                        href="{{ route('home') }}"
                        class="inline-flex items-center gap-1 rounded-lg border border-slate-300 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-800 px-2.5 py-1 font-medium text-slate-700 dark:text-slate-200 hover:border-indigo-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                    >
                        Reset filter
                    </a>
                @endif
            </div>
        </div>

        @if ($articles && $articles->count() > 0)
            <div class="grid grid-cols-1 gap-4">
                @foreach ($articles as $article)
                    <x-public.article-card :article="$article" variant="feed" />
                @endforeach
            </div>

            @if ($articles->hasPages())
                <nav aria-label="Paginasi artikel" class="pt-2">
                    {{ $articles->links() }}
                </nav>
            @endif
        @else
            <div data-nosnippet class="rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-8 text-center">
                <div class="mx-auto mb-3 inline-flex h-11 w-11 items-center justify-center rounded-xl bg-slate-200/80 dark:bg-slate-800 text-slate-500 dark:text-slate-400">
                    <x-admin.icon name="{{ $search !== '' ? 'search' : 'document' }}" class="w-5 h-5" />
                </div>
                <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                    @if ($search !== '')
                        Tidak ditemukan artikel untuk &ldquo;{{ $search }}&rdquo;.
                    @elseif ($headline)
                        Belum ada artikel tambahan di luar Berita Utama.
                    @else
                        Belum ada artikel yang dipublikasikan.
                    @endif
                </p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    @if ($isFiltered)
                        Coba gunakan kata kunci lain atau pilih tab kategori Semua.
                    @else
                        Artikel baru yang diterbitkan akan tampil otomatis di bagian ini.
                    @endif
                </p>
                @if ($isFiltered)
                    <a
                        href="{{ route('home') }}"
                        class="mt-4 inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 dark:bg-indigo-500 px-4 py-2 text-xs font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition"
                    >
                        Tampilkan Semua Artikel
                    </a>
                @endif
            </div>
        @endif
    </section>
@endsection

@section('right-rail')
    @if ($rightRailTopAd)
        <x-ad-slot :ad="$rightRailTopAd" variant="sidebar-box" />
    @endif

    <section
        aria-labelledby="side-articles-heading"
        class="rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-4 shadow-sm"
    >
        <x-public.section-heading
            tag="h2"
            id="side-articles-heading"
            size="sm"
            title="Artikel Lainnya"
            class="mb-3 pb-2 border-b border-slate-200 dark:border-slate-800 w-full"
        />

        @if ($sideArticles->isNotEmpty())
            <ol class="space-y-3">
                @foreach ($sideArticles as $index => $sideArticle)
                    <x-public.article-card
                        :article="$sideArticle"
                        variant="compact"
                        :index="$index"
                    />
                @endforeach
            </ol>
        @else
            <p data-nosnippet class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                Daftar artikel populer dan rekomendasi lainnya akan muncul di sini setelah konten dipublikasikan.
            </p>
        @endif
    </section>

    @if ($rightRailBottomAd)
        <x-ad-slot :ad="$rightRailBottomAd" variant="sidebar-box" />
    @endif
@endsection
