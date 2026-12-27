@props([
    'article',
    'variant' => 'feed',
    'index' => null,
])

@php
    $articleUrl = $article->publicUrl();
    $coverUrl = $article->publicCoverUrl();
    $primaryCategory = $article->categories->first();
    $readingMinutes = max(1, (int) $article->reading_time_minutes);
    $publishedIso = $article->published_at?->toIso8601String();
    $publishedLabel = $article->formattedPublishedDate();
    $imageAlt = $article->featured_image_alt ?: $article->title;
@endphp

@if ($variant === 'headline')
    <article class="pub-card group rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 hover:border-indigo-400/80 dark:hover:border-indigo-500/60 shadow-sm overflow-hidden grid grid-cols-1 lg:grid-cols-12 transition">
        <a
            href="{{ $articleUrl }}"
            class="block lg:col-span-7 bg-slate-200 dark:bg-slate-800 aspect-[16/9] lg:aspect-auto lg:min-h-[340px] overflow-hidden"
            tabindex="-1"
            aria-hidden="true"
        >
            @if ($coverUrl)
                <img
                    src="{{ $coverUrl }}"
                    alt="{{ $imageAlt }}"
                    loading="eager"
                    fetchpriority="high"
                    decoding="async"
                    class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-[1.03]"
                >
            @else
                <div class="h-full w-full flex flex-col items-center justify-center gap-2 bg-gradient-to-br from-indigo-100 via-slate-200 to-slate-300 dark:from-indigo-950/70 dark:via-slate-800 dark:to-slate-900 text-slate-500 dark:text-slate-400 p-6">
                    <x-admin.icon name="image" class="w-10 h-10 opacity-60" />
                    <span class="text-xs font-medium">Gambar Berita Utama</span>
                </div>
            @endif
        </a>

        <div class="lg:col-span-5 p-5 sm:p-7 flex flex-col justify-between gap-4">
            <div class="space-y-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="inline-flex items-center rounded-md bg-indigo-600 dark:bg-indigo-500 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-50 shadow-sm">
                        Headline
                    </span>
                    @foreach ($article->categories->take(3) as $cat)
                        <a
                            href="{{ route('home', ['kategori' => $cat->slug]) }}"
                            class="inline-flex items-center rounded-full border border-indigo-200 dark:border-indigo-900 bg-indigo-50 dark:bg-indigo-950/60 px-2.5 py-0.5 text-[11px] font-medium text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-900/70 transition"
                        >
                            {{ $cat->name }}
                        </a>
                    @endforeach
                </div>

                <h2 class="text-xl sm:text-2xl font-bold leading-snug tracking-tight text-slate-900 dark:text-slate-100">
                    <a
                        href="{{ $articleUrl }}"
                        class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors focus:outline-none focus-visible:underline"
                    >
                        {{ $article->title }}
                    </a>
                </h2>

                <p class="text-sm sm:text-[15px] leading-relaxed text-slate-600 dark:text-slate-400">
                    {{ $article->summary(200) }}
                </p>

                <div class="pt-1">
                    <a
                        href="{{ $articleUrl }}"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300 transition"
                    >
                        <span>Baca selengkapnya</span>
                        <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                    </a>
                </div>
            </div>

            <footer class="flex flex-wrap items-center gap-x-4 gap-y-2 pt-4 border-t border-slate-200/90 dark:border-slate-800 text-xs text-slate-500 dark:text-slate-400">
                @if ($article->author)
                    <span class="inline-flex items-center gap-1.5 font-medium text-slate-700 dark:text-slate-300">
                        <x-admin.icon name="user" class="w-3.5 h-3.5" />
                        <span>{{ $article->author->name }}</span>
                    </span>
                @endif
                <span class="inline-flex items-center gap-1">
                    <x-admin.icon name="calendar" class="w-3.5 h-3.5" />
                    <time @if ($publishedIso) datetime="{{ $publishedIso }}" @endif>{{ $publishedLabel }}</time>
                </span>
                <span class="inline-flex items-center gap-1">
                    <x-admin.icon name="clock" class="w-3.5 h-3.5" />
                    <span>{{ $readingMinutes }} mnt baca</span>
                </span>
            </footer>
        </div>
    </article>
@elseif ($variant === 'compact')
    <li class="group flex items-start gap-3 pb-3 last:pb-0 border-b last:border-b-0 border-slate-200/80 dark:border-slate-800">
        <a href="{{ $articleUrl }}" class="shrink-0" tabindex="-1" aria-hidden="true">
            @if ($coverUrl)
                <img
                    src="{{ $coverUrl }}"
                    alt="{{ $imageAlt }}"
                    loading="lazy"
                    decoding="async"
                    class="h-14 w-16 rounded-lg object-cover bg-slate-200 dark:bg-slate-800 transition-transform duration-300 group-hover:scale-[1.04]"
                >
            @else
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 dark:bg-indigo-950/70 text-xs font-bold text-indigo-700 dark:text-indigo-300">
                    {{ str_pad((string) (($index ?? 0) + 1), 2, '0', STR_PAD_LEFT) }}
                </span>
            @endif
        </a>

        <div class="min-w-0 flex-1 space-y-1">
            @if ($primaryCategory)
                <a
                    href="{{ route('home', ['kategori' => $primaryCategory->slug]) }}"
                    class="block text-[11px] font-medium text-indigo-600 dark:text-indigo-400 hover:underline truncate"
                >
                    {{ $primaryCategory->name }}
                </a>
            @endif
            <h3 class="text-xs font-semibold leading-snug text-slate-900 dark:text-slate-100 line-clamp-2">
                <a
                    href="{{ $articleUrl }}"
                    class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors focus:outline-none focus-visible:underline"
                >
                    {{ $article->title }}
                </a>
            </h3>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">
                <time @if ($publishedIso) datetime="{{ $publishedIso }}" @endif>{{ $publishedLabel }}</time>
            </p>
        </div>
    </li>
@else
    <article class="pub-card group rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 hover:border-indigo-400/70 dark:hover:border-indigo-500/60 shadow-sm overflow-hidden grid grid-cols-1 sm:grid-cols-12 transition">
        <a
            href="{{ $articleUrl }}"
            class="block sm:col-span-4 bg-slate-200 dark:bg-slate-800 aspect-[16/10] sm:aspect-auto sm:min-h-[168px] overflow-hidden"
            tabindex="-1"
            aria-hidden="true"
        >
            @if ($coverUrl)
                <img
                    src="{{ $coverUrl }}"
                    alt="{{ $imageAlt }}"
                    loading="lazy"
                    decoding="async"
                    class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-[1.03]"
                >
            @else
                <div class="h-full w-full flex flex-col items-center justify-center gap-1.5 bg-gradient-to-br from-slate-200 via-slate-100 to-indigo-100/70 dark:from-slate-800 dark:via-slate-800 dark:to-indigo-950/50 text-slate-400 dark:text-slate-500">
                    <x-admin.icon name="image" class="w-7 h-7 opacity-70" />
                    <span class="text-[11px] font-medium">Tanpa Sampul</span>
                </div>
            @endif
        </a>

        <div class="sm:col-span-8 p-4 sm:p-5 flex flex-col justify-between gap-3">
            <div class="space-y-2">
                @if ($article->categories->isNotEmpty())
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($article->categories->take(3) as $cat)
                            <a
                                href="{{ route('home', ['kategori' => $cat->slug]) }}"
                                class="inline-flex items-center rounded-full bg-indigo-50 dark:bg-indigo-950/70 border border-indigo-200/80 dark:border-indigo-900 px-2.5 py-0.5 text-[11px] font-medium text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-900/80 transition"
                            >
                                {{ $cat->name }}
                            </a>
                        @endforeach
                    </div>
                @endif

                <h3 class="text-base sm:text-lg font-semibold leading-snug text-slate-900 dark:text-slate-100">
                    <a
                        href="{{ $articleUrl }}"
                        class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors focus:outline-none focus-visible:underline"
                    >
                        {{ $article->title }}
                    </a>
                </h3>

                <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-400 line-clamp-2">
                    {{ $article->summary(150) }}
                </p>
            </div>

            <footer class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 dark:text-slate-400">
                <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1">
                    @if ($article->author)
                        <span class="font-medium text-slate-700 dark:text-slate-300">{{ $article->author->name }}</span>
                    @endif
                    <time @if ($publishedIso) datetime="{{ $publishedIso }}" @endif>{{ $publishedLabel }}</time>
                    <span class="inline-flex items-center gap-1">
                        <x-admin.icon name="clock" class="w-3.5 h-3.5" />
                        <span>{{ $readingMinutes }} mnt</span>
                    </span>
                </div>

                <a
                    href="{{ $articleUrl }}"
                    class="inline-flex items-center gap-1 font-semibold text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300 transition whitespace-nowrap"
                >
                    <span>Baca</span>
                    <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                </a>
            </footer>
        </div>
    </article>
@endif
