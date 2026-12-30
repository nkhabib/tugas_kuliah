@props([
    'siteSettings',
    'activeCategory' => null,
    'search' => '',
    'topbarAd' => null,
])

@php
    $siteName = $siteSettings->site_name ?? 'Portal Editorial';
    $tagline = $siteSettings->tagline;
    $logoUrl = $siteSettings->logoUrl();
    $logoDarkUrl = $siteSettings->logoDarkUrl() ?: $logoUrl;
@endphp

<header class="pub-header sticky top-0 z-40 border-b border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb]/95 dark:bg-slate-900/95 backdrop-blur-md">
    <div class="pub-container max-w-7xl mx-auto px-4 sm:px-6 py-3">
        <div class="flex flex-wrap lg:flex-nowrap items-center gap-3 lg:gap-4">
            {{-- Brand --}}
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 shrink-0 min-w-0">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $siteName }}" class="h-9 max-w-[140px] object-contain dark:hidden">
                    <img src="{{ $logoDarkUrl }}" alt="{{ $siteName }}" class="h-9 max-w-[140px] object-contain hidden dark:block">
                @else
                    <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-indigo-600 dark:bg-indigo-500 text-xs font-bold tracking-wide text-slate-50 shadow-sm">
                        {{ $siteSettings->initials() }}
                    </span>
                @endif
                <div class="min-w-0">
                    <p class="text-sm font-bold tracking-tight text-slate-900 dark:text-slate-100 truncate">{{ $siteName }}</p>
                    @if ($tagline)
                        <p class="hidden sm:block text-[11px] text-slate-500 dark:text-slate-400 truncate max-w-[170px]">{{ $tagline }}</p>
                    @endif
                </div>
            </a>

            {{-- Search Form --}}
            <form
                method="GET"
                action="{{ route('home') }}"
                role="search"
                aria-label="Cari artikel"
                class="order-3 lg:order-2 w-full lg:flex-1 {{ $topbarAd ? 'lg:max-w-md' : 'lg:max-w-xl lg:mx-auto' }}"
            >
                @if ($activeCategory)
                    <input type="hidden" name="kategori" value="{{ $activeCategory->slug }}">
                @endif
                <div class="relative flex items-center">
                    <x-admin.icon name="search" class="pointer-events-none absolute left-3 w-4 h-4 text-slate-400 dark:text-slate-500" />
                    <label for="home-search-input" class="sr-only">Cari berita atau artikel</label>
                    <input
                        id="home-search-input"
                        type="search"
                        name="q"
                        value="{{ $search }}"
                        maxlength="100"
                        placeholder="Cari berita, artikel, atau penulis..."
                        class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-800/90 py-2 pl-9 pr-20 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 transition"
                    >
                    <button
                        type="submit"
                        class="absolute right-1.5 inline-flex items-center rounded-lg bg-indigo-600 dark:bg-indigo-500 px-3 py-1 text-xs font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition"
                    >
                        Cari
                    </button>
                </div>
            </form>

            {{-- Top Bar Ad Space --}}
            @if ($topbarAd)
                <div class="hidden md:block lg:order-3 flex-1 max-w-xs xl:max-w-sm">
                    <x-ad-slot :ad="$topbarAd" variant="topbar" />
                </div>
            @endif

            {{-- Right Controls: Dashboard / Member / Gabung + Theme Toggle --}}
            <div class="order-2 lg:order-4 ml-auto flex items-center gap-2 shrink-0">
                @auth
                    <a
                        href="{{ route('admin.dashboard') }}"
                        class="pub-btn inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 dark:bg-indigo-500 px-3.5 py-2 text-xs sm:text-sm font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 shadow-sm transition"
                    >
                        <x-admin.icon name="home" class="w-4 h-4" />
                        <span>Dashboard</span>
                    </a>
                @elseif (auth('member')->check())
                    <a
                        href="{{ route('member.dashboard') }}"
                        class="pub-btn inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 dark:bg-indigo-500 px-3.5 py-2 text-xs sm:text-sm font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 shadow-sm transition"
                    >
                        <x-admin.icon name="user" class="w-4 h-4" />
                        <span>Dashboard Saya</span>
                    </a>
                @else
                    <a
                        href="{{ route('member.login') }}"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 px-3.5 py-2 text-xs sm:text-sm font-semibold text-slate-800 dark:text-slate-100 hover:bg-slate-200 dark:hover:bg-slate-700 transition"
                    >
                        <span>Masuk</span>
                    </a>

                    <button
                        type="button"
                        id="open-join-dialog"
                        class="pub-btn inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 dark:bg-indigo-500 px-3.5 py-2 text-xs sm:text-sm font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 shadow-sm transition"
                    >
                        <x-admin.icon name="user-plus" class="w-4 h-4" />
                        <span>Gabung</span>
                    </button>
                @endauth

                <button
                    type="button"
                    id="public-theme-toggle"
                    aria-label="Ubah tema tampilan"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-700 transition"
                >
                    <span class="dark:hidden inline-flex items-center">
                        <x-admin.icon name="moon" class="w-4 h-4" />
                    </span>
                    <span class="hidden dark:inline-flex items-center">
                        <x-admin.icon name="sun" class="w-4 h-4" />
                    </span>
                </button>
            </div>
        </div>
    </div>
</header>
