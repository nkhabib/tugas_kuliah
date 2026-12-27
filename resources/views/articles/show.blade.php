@extends('layouts.public')

@php
    $topbarAd = ($adSlots ?? [])['topbar'] ?? null;
    $bannerAd = ($adSlots ?? [])['banner'] ?? null;
    $leftRailAd = ($adSlots ?? [])['left_rail'] ?? null;
    $rightRailTopAd = ($adSlots ?? [])['right_rail_top'] ?? null;
    $rightRailBottomAd = ($adSlots ?? [])['right_rail_bottom'] ?? null;

    $coverUrl = $article->publicCoverUrl();
    $primaryCategory = $article->categories->first();
    $authorName = $article->author?->name ?? ($siteSettings->site_name ?? 'Redaksi');
    $authorInitial = mb_strtoupper(mb_substr($authorName, 0, 1));
    $publishedIso = ($article->published_at ?? $article->created_at)?->toIso8601String();
    $publishedLabel = $article->formattedPublishedDate('d F Y');
    $readingMinutes = max(1, (int) $article->reading_time_minutes);
    $canonicalUrl = $article->publicUrl();
    $encodedUrl = urlencode($canonicalUrl);
    $encodedTitle = urlencode($article->title);
    $tags = is_array($article->tags) ? array_values(array_filter($article->tags, static fn ($tag): bool => trim((string) $tag) !== '')) : [];
@endphp

@section('left-rail')@if ($leftRailAd)<x-ad-slot :ad="$leftRailAd" variant="sidebar-vertical" class="xl:min-h-[600px]" />@endif @endsection

@section('content')
    {{-- Category Tabs --}}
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

    {{-- Banner Ad Slot --}}
    @if ($bannerAd)
        <section aria-label="Banner iklan utama">
            <x-ad-slot :ad="$bannerAd" variant="banner" />
        </section>
    @endif

    {{-- Main Article Container --}}
    <article class="pub-card rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 shadow-sm overflow-hidden">
        <div class="p-5 sm:p-8 lg:p-10">
            {{-- Breadcrumb --}}
            <nav aria-label="Breadcrumb" class="mb-5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                <a href="{{ route('home') }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 font-medium transition">
                    Beranda
                </a>
                @if ($primaryCategory)
                    <span aria-hidden="true" class="text-slate-400 dark:text-slate-600">/</span>
                    <a
                        href="{{ route('home', ['kategori' => $primaryCategory->slug]) }}"
                        class="hover:text-indigo-600 dark:hover:text-indigo-400 font-medium transition"
                    >
                        {{ $primaryCategory->name }}
                    </a>
                @endif
                <span aria-hidden="true" class="text-slate-400 dark:text-slate-600">/</span>
                <span class="text-slate-700 dark:text-slate-300 truncate max-w-[260px] sm:max-w-md" aria-current="page">
                    {{ $article->title }}
                </span>
            </nav>

            {{-- Category Badges --}}
            @if ($article->categories->isNotEmpty())
                <div class="mb-4 flex flex-wrap items-center gap-1.5">
                    @if ($article->is_featured)
                        <span class="inline-flex items-center rounded-md bg-indigo-600 dark:bg-indigo-500 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-50 shadow-sm">
                            Unggulan
                        </span>
                    @endif
                    @foreach ($article->categories as $category)
                        <a
                            href="{{ route('home', ['kategori' => $category->slug]) }}"
                            class="inline-flex items-center rounded-full border border-indigo-200 dark:border-indigo-900 bg-indigo-50 dark:bg-indigo-950/60 px-3 py-0.5 text-xs font-medium text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-900/70 transition"
                        >
                            {{ $category->name }}
                        </a>
                    @endforeach
                </div>
            @endif

            {{-- Title --}}
            <header class="space-y-5">
                <h1 class="text-2xl sm:text-3xl lg:text-[2.2rem] font-extrabold leading-[1.2] tracking-tight text-slate-900 dark:text-slate-50">
                    {{ $article->title }}
                </h1>

                @if ($article->excerpt)
                    <p class="rounded-xl border-l-4 border-indigo-500 bg-slate-200/60 dark:bg-slate-800/60 px-4 sm:px-5 py-3.5 text-sm sm:text-base italic leading-relaxed text-slate-700 dark:text-slate-300">
                        {{ $article->excerpt }}
                    </p>
                @endif

                {{-- Author, Meta & Share Toolbar --}}
                <div class="flex flex-col gap-4 border-y border-slate-300/80 dark:border-slate-800 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-3 min-w-0">
                        <span
                            aria-hidden="true"
                            class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-600 dark:bg-indigo-500 text-sm font-bold text-slate-50 shadow-sm"
                        >
                            {{ $authorInitial }}
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">
                                {{ $authorName }}
                            </p>
                            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-0.5 text-xs text-slate-500 dark:text-slate-400">
                                <span class="inline-flex items-center gap-1">
                                    <x-admin.icon name="calendar" class="w-3.5 h-3.5" />
                                    <time @if ($publishedIso) datetime="{{ $publishedIso }}" @endif>{{ $publishedLabel }}</time>
                                </span>
                                <span aria-hidden="true">&bull;</span>
                                <span class="inline-flex items-center gap-1">
                                    <x-admin.icon name="clock" class="w-3.5 h-3.5" />
                                    <span>{{ $readingMinutes }} mnt baca</span>
                                </span>
                                <span aria-hidden="true">&bull;</span>
                                <span class="inline-flex items-center gap-1">
                                    <x-admin.icon name="eye" class="w-3.5 h-3.5" />
                                    <span>{{ number_format((int) $article->views_count) }} dibaca</span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 shrink-0" aria-label="Bagikan artikel">
                        <span class="mr-1 text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            Bagikan
                        </span>
                        <a
                            href="https://wa.me/?text={{ $encodedTitle }}%20{{ $encodedUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center justify-center rounded-lg border border-slate-300 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-800 px-2.5 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:border-emerald-500 hover:text-emerald-600 dark:hover:text-emerald-400 transition"
                        >
                            WhatsApp
                        </a>
                        <a
                            href="https://twitter.com/intent/tweet?text={{ $encodedTitle }}&url={{ $encodedUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center justify-center rounded-lg border border-slate-300 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-800 px-2.5 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:border-indigo-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                        >
                            X
                        </a>
                        <a
                            href="https://www.facebook.com/sharer/sharer.php?u={{ $encodedUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center justify-center rounded-lg border border-slate-300 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-800 px-2.5 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:border-blue-500 hover:text-blue-600 dark:hover:text-blue-400 transition"
                        >
                            Facebook
                        </a>
                        <button
                            type="button"
                            data-copy-url="{{ $canonicalUrl }}"
                            class="js-copy-article-link inline-flex items-center justify-center gap-1 rounded-lg border border-slate-300 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-800 px-2.5 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:border-indigo-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition cursor-pointer"
                        >
                            <span>Salin Tautan</span>
                        </button>
                    </div>
                </div>
            </header>

            {{-- Featured Cover Image --}}
            @if ($coverUrl)
                <figure class="my-7 overflow-hidden rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-slate-200 dark:bg-slate-950 shadow-sm">
                    <img
                        src="{{ $coverUrl }}"
                        alt="{{ $article->featured_image_alt ?: $article->title }}"
                        loading="eager"
                        fetchpriority="high"
                        decoding="async"
                        class="w-full max-h-[30rem] object-cover"
                    >
                    @if ($article->featured_image_caption)
                        <figcaption class="border-t border-slate-300/70 dark:border-slate-800 bg-slate-100/80 dark:bg-slate-900/80 px-4 py-2.5 text-xs italic text-slate-600 dark:text-slate-400">
                            {{ $article->featured_image_caption }}
                        </figcaption>
                    @endif
                </figure>
            @else
                <div class="mt-6"></div>
            @endif

            {{-- Reading-Optimized Article Body --}}
            <div
                class="article-prose max-w-none space-y-5 text-[15.5px] sm:text-[17px] leading-[1.85] text-slate-800 dark:text-slate-200 [&_h1]:text-2xl sm:[&_h1]:text-3xl [&_h1]:font-bold [&_h1]:leading-tight [&_h1]:text-slate-900 dark:[&_h1]:text-slate-50 [&_h1]:mt-8 [&_h1]:mb-3 [&_h2]:text-xl sm:[&_h2]:text-2xl [&_h2]:font-bold [&_h2]:leading-snug [&_h2]:text-slate-900 dark:[&_h2]:text-slate-50 [&_h2]:mt-8 [&_h2]:mb-3 [&_h2]:pb-1.5 [&_h2]:border-b [&_h2]:border-slate-200 dark:[&_h2]:border-slate-800 [&_h3]:text-lg sm:[&_h3]:text-xl [&_h3]:font-semibold [&_h3]:text-slate-900 dark:[&_h3]:text-slate-100 [&_h3]:mt-6 [&_h3]:mb-2 [&_p]:my-4 [&_strong]:font-semibold [&_strong]:text-slate-900 dark:[&_strong]:text-slate-50 [&_ul]:list-disc [&_ul]:pl-6 [&_ul]:my-4 [&_ul]:space-y-2 [&_ol]:list-decimal [&_ol]:pl-6 [&_ol]:my-4 [&_ol]:space-y-2 [&_blockquote]:my-6 [&_blockquote]:rounded-r-xl [&_blockquote]:border-l-4 [&_blockquote]:border-indigo-500 [&_blockquote]:bg-indigo-50/70 dark:[&_blockquote]:bg-indigo-950/30 [&_blockquote]:px-5 [&_blockquote]:py-3.5 [&_blockquote]:italic [&_blockquote]:text-slate-700 dark:[&_blockquote]:text-slate-300 [&_code]:rounded [&_code]:bg-slate-200/80 dark:[&_code]:bg-slate-800 [&_code]:px-1.5 [&_code]:py-0.5 [&_code]:font-mono [&_code]:text-[0.875em] [&_code]:text-indigo-700 dark:[&_code]:text-indigo-300 [&_pre]:my-6 [&_pre]:rounded-xl [&_pre]:bg-slate-900 dark:[&_pre]:bg-slate-950 [&_pre]:border [&_pre]:border-slate-700/70 [&_pre]:text-slate-100 [&_pre]:p-4 [&_pre]:overflow-x-auto [&_pre_code]:bg-transparent [&_pre_code]:p-0 [&_pre_code]:text-slate-100 [&_a]:font-medium [&_a]:text-indigo-600 dark:[&_a]:text-indigo-400 [&_a]:underline [&_a]:underline-offset-2 hover:[&_a]:text-indigo-700 dark:hover:[&_a]:text-indigo-300 [&_hr]:my-8 [&_hr]:border-slate-300/80 dark:[&_hr]:border-slate-800 [&_img]:max-w-full [&_img]:h-auto [&_img]:rounded-xl [&_img]:my-6 [&_img]:mx-auto [&_img]:border [&_img]:border-slate-300/80 dark:[&_img]:border-slate-700 [&_img]:shadow-sm [&_table]:w-full [&_table]:my-6 [&_table]:border-collapse [&_table]:text-sm [&_th]:border [&_th]:border-slate-300 dark:[&_th]:border-slate-700 [&_th]:bg-slate-200/70 dark:[&_th]:bg-slate-800 [&_th]:px-3 [&_th]:py-2 [&_th]:text-left [&_th]:font-semibold [&_td]:border [&_td]:border-slate-300/80 dark:[&_td]:border-slate-800 [&_td]:px-3 [&_td]:py-2"
            >
                {!! $renderedHtml !!}
            </div>

            {{-- Tags --}}
            @if ($tags !== [])
                <div class="mt-8 pt-6 border-t border-slate-300/80 dark:border-slate-800">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 mr-1">
                            <x-admin.icon name="tag" class="w-3.5 h-3.5" />
                            <span>Tag</span>
                        </span>
                        @foreach ($tags as $tag)
                            <a
                                href="{{ route('home', ['q' => $tag]) }}"
                                class="inline-flex items-center rounded-full border border-slate-300 dark:border-slate-700 bg-slate-200/70 dark:bg-slate-800 px-3 py-1 text-xs font-medium text-slate-700 dark:text-slate-300 hover:border-indigo-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                            >
                                #{{ $tag }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Bottom Navigation Footer --}}
            <footer class="mt-8 pt-5 border-t border-slate-300/80 dark:border-slate-800 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <a
                    href="{{ route('home') }}"
                    class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-800 px-4 py-2 text-xs sm:text-sm font-medium text-slate-800 dark:text-slate-100 hover:border-indigo-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>Kembali ke Beranda</span>
                </a>

                <p class="text-xs text-slate-500 dark:text-slate-400">
                    {{ number_format($wordCount) }} kata &bull; Est. {{ $readingMinutes }} menit baca
                </p>
            </footer>
        </div>
    </article>

    {{-- Related Articles --}}
    @if ($relatedArticles->isNotEmpty())
        <section aria-labelledby="related-articles-heading" class="space-y-4">
            <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-300/80 dark:border-slate-800">
                <x-public.section-heading
                    tag="h2"
                    id="related-articles-heading"
                    title="Baca Juga"
                />
                @if ($primaryCategory)
                    <a
                        href="{{ route('home', ['kategori' => $primaryCategory->slug]) }}"
                        class="text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline shrink-0"
                    >
                        Lihat semua {{ $primaryCategory->name }}
                    </a>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                @foreach ($relatedArticles as $related)
                    @php
                        $relatedCover = $related->publicCoverUrl();
                        $relatedCategory = $related->categories->first();
                    @endphp
                    <article class="pub-card group rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 hover:border-indigo-400/70 dark:hover:border-indigo-500/60 shadow-sm overflow-hidden flex flex-col transition">
                        <a
                            href="{{ $related->publicUrl() }}"
                            class="block aspect-[16/9] bg-slate-200 dark:bg-slate-800 overflow-hidden"
                            tabindex="-1"
                            aria-hidden="true"
                        >
                            @if ($relatedCover)
                                <img
                                    src="{{ $relatedCover }}"
                                    alt="{{ $related->featured_image_alt ?: $related->title }}"
                                    loading="lazy"
                                    decoding="async"
                                    class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-[1.03]"
                                >
                            @else
                                <div class="h-full w-full flex items-center justify-center bg-gradient-to-br from-slate-200 via-slate-100 to-indigo-100/70 dark:from-slate-800 dark:via-slate-800 dark:to-indigo-950/50 text-slate-400 dark:text-slate-500">
                                    <x-admin.icon name="image" class="w-8 h-8 opacity-60" />
                                </div>
                            @endif
                        </a>

                        <div class="p-4 flex flex-1 flex-col justify-between gap-2.5">
                            <div class="space-y-1.5">
                                @if ($relatedCategory)
                                    <a
                                        href="{{ route('home', ['kategori' => $relatedCategory->slug]) }}"
                                        class="inline-block text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline"
                                    >
                                        {{ $relatedCategory->name }}
                                    </a>
                                @endif
                                <h3 class="text-sm sm:text-[15px] font-semibold leading-snug text-slate-900 dark:text-slate-100 line-clamp-2">
                                    <a href="{{ $related->publicUrl() }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
                                        {{ $related->title }}
                                    </a>
                                </h3>
                            </div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                {{ $related->formattedPublishedDate() }} &bull; {{ max(1, (int) $related->reading_time_minutes) }} mnt baca
                            </p>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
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
            <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                Daftar artikel populer dan rekomendasi lainnya akan muncul di sini setelah konten dipublikasikan.
            </p>
        @endif
    </section>

    @if ($rightRailBottomAd)
        <x-ad-slot :ad="$rightRailBottomAd" variant="sidebar-box" />
    @endif
@endsection

@push('scripts')
    <script>
        (function () {
            document.querySelectorAll('.js-copy-article-link').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const url = btn.getAttribute('data-copy-url') || window.location.href;
                    const label = btn.querySelector('span');
                    const originalText = label ? label.textContent : 'Salin Tautan';

                    try {
                        if (navigator.clipboard && window.isSecureContext) {
                            await navigator.clipboard.writeText(url);
                        } else {
                            const temp = document.createElement('textarea');
                            temp.value = url;
                            temp.setAttribute('readonly', '');
                            temp.style.position = 'fixed';
                            temp.style.opacity = '0';
                            document.body.appendChild(temp);
                            temp.select();
                            document.execCommand('copy');
                            document.body.removeChild(temp);
                        }

                        if (label) label.textContent = 'Tersalin!';
                        btn.classList.add('border-emerald-500', 'text-emerald-600', 'dark:text-emerald-400');

                        setTimeout(() => {
                            if (label) label.textContent = originalText;
                            btn.classList.remove('border-emerald-500', 'text-emerald-600', 'dark:text-emerald-400');
                        }, 2000);
                    } catch {
                        if (label) label.textContent = 'Gagal menyalin';
                        setTimeout(() => {
                            if (label) label.textContent = originalText;
                        }, 2000);
                    }
                });
            });
        })();
    </script>
@endpush
