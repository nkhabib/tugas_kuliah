<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <x-public.seo-meta :seo="$seo ?? []" :site-settings="$siteSettings" />

        <x-theme-script />

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @else
            <style>
                *, *::before, *::after { box-sizing: border-box; }
                :root {
                    color-scheme: light;
                    --bg-page: #e9eef5;
                    --bg-surface: #f5f7fb;
                    --bg-card: #f8fafc;
                    --text-main: #0f172a;
                    --text-muted: #475569;
                    --border-color: #cbd5e1;
                    --accent: #4f46e5;
                    --accent-hover: #4338ca;
                }
                html.dark {
                    color-scheme: dark;
                    --bg-page: #0b1120;
                    --bg-surface: #111827;
                    --bg-card: #1e293b;
                    --text-main: #e2e8f0;
                    --text-muted: #94a3b8;
                    --border-color: #293548;
                    --accent: #6366f1;
                    --accent-hover: #4f46e5;
                }
                body {
                    margin: 0;
                    min-height: 100vh;
                    display: flex;
                    flex-direction: column;
                    font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                    background: var(--bg-page);
                    color: var(--text-main);
                    -webkit-font-smoothing: antialiased;
                }
                a { color: inherit; text-decoration: none; }
                button { font: inherit; color: inherit; cursor: pointer; }
                .pub-container { width: 100%; max-width: 80rem; margin-inline: auto; padding-inline: 1rem; }
                .pub-header { border-bottom: 1px solid var(--border-color); background: var(--bg-surface); }
                .pub-ad { border: 1px dashed var(--border-color); border-radius: 0.75rem; background: var(--bg-surface); padding: 1rem; text-align: center; color: var(--text-muted); }
                .pub-card { border: 1px solid var(--border-color); border-radius: 1rem; background: var(--bg-surface); overflow: hidden; }
                .pub-btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.55rem 1rem; border-radius: 0.5rem; border: 0; background: var(--accent); color: #f8fafc; font-size: 0.875rem; font-weight: 600; }
                .pub-btn:hover { background: var(--accent-hover); }
                .pub-grid { display: grid; grid-template-columns: 1fr; gap: 1.25rem; }
                @media (min-width: 1024px) {
                    .pub-grid-right { grid-template-columns: minmax(0, 1fr) 300px; max-width: 80rem; margin-inline: auto; }
                }
                @media (min-width: 1280px) {
                    .pub-grid-both { grid-template-columns: 180px minmax(0, 1fr) 230px; }
                    .pub-grid-left { grid-template-columns: 200px minmax(0, 1fr); max-width: 80rem; margin-inline: auto; }
                }
                .pub-footer { border-top: 1px solid var(--border-color); background: var(--bg-surface); padding-block: 2rem; margin-top: 2rem; }
                .hidden { display: none; }
            </style>
        @endif

        @stack('head')
    </head>
    <body class="min-h-screen flex flex-col bg-[#e9eef5] text-slate-900 dark:bg-slate-950 dark:text-slate-200 antialiased">
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-indigo-600 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-slate-50 focus:shadow-lg"
        >
            Langsung ke konten utama
        </a>

        <x-public.header
            :site-settings="$siteSettings"
            :active-category="$activeCategory ?? null"
            :search="$search ?? ''"
            :topbar-ad="($adSlots ?? [])['topbar'] ?? null"
        />

        @php
            $leftRailContent = trim($__env->yieldContent('left-rail'));
            $rightRailContent = trim($__env->yieldContent('right-rail'));
            $hasLeftRail = $leftRailContent !== '';
            $hasRightRail = $rightRailContent !== '';
        @endphp

        <div class="flex-1 w-full py-4 sm:py-5">
            @if ($hasLeftRail && $hasRightRail)
                <div class="pub-grid pub-grid-both w-full max-w-[1800px] mx-auto px-3 sm:px-4 grid grid-cols-1 xl:grid-cols-[180px_minmax(0,1fr)_220px] 2xl:grid-cols-[210px_minmax(0,1fr)_260px] gap-4 2xl:gap-6 items-start">
                    {{-- Outer Left Rail (Skin Ad) --}}
                    <div class="order-3 xl:order-1 xl:sticky xl:top-[5.25rem]">
                        {!! $leftRailContent !!}
                    </div>

                    {{-- Center Main Column --}}
                    <main id="main-content" class="order-1 xl:order-2 min-w-0 space-y-5">
                        @yield('content')
                    </main>

                    {{-- Outer Right Rail (Ad / Image / Other Articles) --}}
                    <div class="order-2 xl:order-3 space-y-4 xl:sticky xl:top-[5.25rem]">
                        {!! $rightRailContent !!}
                    </div>
                </div>
            @elseif ($hasRightRail)
                <div class="pub-grid pub-grid-right max-w-7xl mx-auto px-4 sm:px-6 grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_300px] xl:grid-cols-[minmax(0,1fr)_320px] gap-6 items-start">
                    {{-- Main Column --}}
                    <main id="main-content" class="min-w-0 space-y-5">
                        @yield('content')
                    </main>

                    {{-- Right Rail --}}
                    <div class="space-y-4 lg:sticky lg:top-[5.25rem]">
                        {!! $rightRailContent !!}
                    </div>
                </div>
            @elseif ($hasLeftRail)
                <div class="pub-grid pub-grid-left max-w-7xl mx-auto px-4 sm:px-6 grid grid-cols-1 xl:grid-cols-[210px_minmax(0,1fr)] gap-6 items-start">
                    {{-- Left Rail --}}
                    <div class="order-2 xl:order-1 xl:sticky xl:top-[5.25rem]">
                        {!! $leftRailContent !!}
                    </div>

                    {{-- Main Column --}}
                    <main id="main-content" class="order-1 xl:order-2 min-w-0 space-y-5">
                        @yield('content')
                    </main>
                </div>
            @else
                <main id="main-content" class="pub-container max-w-7xl mx-auto px-4 sm:px-6 space-y-6">
                    @yield('content')
                </main>
            @endif
        </div>

        <x-public.footer :site-settings="$siteSettings" />

        @guest
            <x-public.join-dialog :site-settings="$siteSettings" />
        @endguest

        <script>
            (function () {
                const toggleBtn = document.getElementById('public-theme-toggle');
                if (toggleBtn) {
                    const syncLabel = () => {
                        const isDark = document.documentElement.classList.contains('dark');
                        toggleBtn.setAttribute('aria-label', isDark ? 'Ubah ke mode terang' : 'Ubah ke mode gelap');
                        toggleBtn.setAttribute('title', isDark ? 'Mode Terang' : 'Mode Gelap');
                    };
                    syncLabel();
                    toggleBtn.addEventListener('click', () => {
                        const isDark = !document.documentElement.classList.contains('dark');
                        localStorage.setItem('theme', isDark ? 'dark' : 'light');
                        document.documentElement.classList.toggle('dark', isDark);
                        document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
                        syncLabel();
                    });
                }

                const dialog = document.getElementById('join-dialog');
                const openBtn = document.getElementById('open-join-dialog');
                const closeBtn = document.getElementById('close-join-dialog');

                if (dialog && openBtn && typeof dialog.showModal === 'function') {
                    openBtn.addEventListener('click', () => dialog.showModal());
                    closeBtn?.addEventListener('click', () => dialog.close());
                    dialog.addEventListener('click', (event) => {
                        if (event.target === dialog) {
                            dialog.close();
                        }
                    });
                }
            })();
        </script>

        @stack('scripts')
    </body>
</html>
