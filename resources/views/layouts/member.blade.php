@php
    $memberUser = auth('member')->user();
    $brandName = $siteSettings->site_name ?? 'Portal Editorial';
    $brandLogoUrl = $siteSettings->logoUrl();
    $brandLogoDarkUrl = $siteSettings->logoDarkUrl() ?: $brandLogoUrl;
    $brandIconUrl = $siteSettings->iconUrl();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @if ($brandIconUrl)
            <link rel="icon" href="{{ $brandIconUrl }}">
        @endif

        <title>{{ isset($title) ? $title.' - '.$brandName : 'Dashboard Member - '.$brandName }}</title>

        <x-theme-script />

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @else
            <style>
                *, *::before, *::after { box-sizing: border-box; }
                [x-cloak] { display: none !important; }
                :root {
                    color-scheme: light;
                    --bg-page: #e9eef5;
                    --bg-surface: #f5f7fb;
                    --bg-card: #f8fafc;
                    --bg-subtle: #e2e8f0;
                    --text-main: #0f172a;
                    --text-muted: #475569;
                    --border-color: #cbd5e1;
                    --accent: #4f46e5;
                    --accent-hover: #4338ca;
                    --accent-text: #f8fafc;
                }
                html.dark {
                    color-scheme: dark;
                    --bg-page: #0b1120;
                    --bg-surface: #111827;
                    --bg-card: #1e293b;
                    --bg-subtle: #1e293b;
                    --text-main: #e2e8f0;
                    --text-muted: #94a3b8;
                    --border-color: #293548;
                    --accent: #6366f1;
                    --accent-hover: #4f46e5;
                    --accent-text: #f8fafc;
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
                button { font: inherit; color: inherit; background: transparent; border: 0; }
                button:not(:disabled), [role="button"]:not([aria-disabled="true"]), a[href], select:not(:disabled) { cursor: pointer; }
                .ui-surface { background: var(--bg-surface); }
                .ui-subtle { background: var(--bg-subtle); color: var(--text-main); }
                .ui-muted { color: var(--text-muted); }
                .ui-btn-primary { background: var(--accent); color: var(--accent-text); border: 1px solid transparent; }
                .ui-btn-secondary { background: var(--bg-subtle); color: var(--text-main); border: 1px solid var(--border-color); }
                .ui-btn-danger { background: #dc2626; color: #f8fafc; border: 1px solid transparent; }
                .ui-loading-overlay { position: fixed; inset: 0; z-index: 9999; align-items: center; justify-content: center; background: rgb(2 6 23 / 0.35); backdrop-filter: blur(2px); }
                .ui-loading-card { display: flex; flex-direction: column; align-items: center; gap: 0.75rem; border-radius: 1rem; border: 1px solid var(--border-color); background: var(--bg-card); padding: 1.25rem 1.75rem; }
                .ui-loading-spinner { width: 2.25rem; height: 2.25rem; border-radius: 9999px; border: 3px solid rgb(99 102 241 / 0.25); border-top-color: var(--accent); animation: ui-spin 0.75s linear infinite; }
                @keyframes ui-spin { to { transform: rotate(360deg); } }
            </style>
        @endif

        @livewireStyles
    </head>
    <body class="min-h-screen flex flex-col bg-[#e9eef5] text-slate-900 dark:bg-slate-950 dark:text-slate-200 antialiased">
        <a
            href="#member-main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-indigo-600 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-slate-50 focus:shadow-lg"
        >
            Langsung ke konten dashboard
        </a>

        <header class="sticky top-0 z-40 border-b border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb]/95 dark:bg-slate-900/95 backdrop-blur-md">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <a href="{{ route('home') }}" class="flex items-center gap-2.5 shrink-0 min-w-0">
                        @if ($brandLogoUrl)
                            <img src="{{ $brandLogoUrl }}" alt="{{ $brandName }}" class="h-8 max-w-[140px] object-contain dark:hidden">
                            <img src="{{ $brandLogoDarkUrl }}" alt="{{ $brandName }}" class="h-8 max-w-[140px] object-contain hidden dark:block">
                        @else
                            <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-indigo-600 dark:bg-indigo-500 text-xs font-bold tracking-wide text-slate-50 shadow-sm">
                                {{ $siteSettings->initials() }}
                            </span>
                        @endif
                        <div class="min-w-0 hidden sm:block">
                            <p class="text-sm font-bold tracking-tight text-slate-900 dark:text-slate-100 truncate">
                                {{ $brandName }}
                            </p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                Ruang Baca Member
                            </p>
                        </div>
                    </a>

                    <span class="hidden md:inline-block h-5 w-px bg-slate-300 dark:bg-slate-700" aria-hidden="true"></span>

                    <nav aria-label="Navigasi Member" class="hidden md:flex items-center gap-1">
                        <a
                            href="{{ route('member.dashboard') }}"
                            class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold bg-indigo-100 text-indigo-700 dark:bg-indigo-950/70 dark:text-indigo-300"
                        >
                            <x-admin.icon name="home" class="w-3.5 h-3.5" />
                            <span>Dashboard</span>
                        </a>
                        <a
                            href="{{ route('home') }}"
                            class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-slate-800 transition"
                        >
                            <x-admin.icon name="globe" class="w-3.5 h-3.5" />
                            <span>Jelajahi Portal</span>
                        </a>
                    </nav>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <a
                        href="{{ route('home') }}"
                        class="md:hidden inline-flex items-center gap-1.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 px-2.5 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-700 transition"
                    >
                        <x-admin.icon name="globe" class="w-3.5 h-3.5" />
                        <span class="hidden sm:inline">Beranda</span>
                    </a>

                    <x-admin.theme-toggle />

                    @if ($memberUser)
                        <div class="hidden sm:flex items-center gap-2 rounded-xl border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5]/80 dark:bg-slate-800/80 pl-1.5 pr-3 py-1">
                            @if ($memberUser->avatar_url)
                                <img
                                    src="{{ $memberUser->avatar_url }}"
                                    alt="{{ $memberUser->name }}"
                                    class="h-6 w-6 rounded-full object-cover border border-slate-300 dark:border-slate-600"
                                    referrerpolicy="no-referrer"
                                >
                            @else
                                <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-indigo-600 dark:bg-indigo-500 text-[10px] font-bold text-slate-50">
                                    {{ strtoupper(substr($memberUser->name, 0, 2)) }}
                                </span>
                            @endif
                            <span class="text-xs font-semibold text-slate-800 dark:text-slate-100 max-w-[140px] truncate">
                                {{ $memberUser->name }}
                            </span>
                        </div>
                    @endif
                </div>
            </div>
        </header>

        <main id="member-main-content" class="flex-1 w-full py-6 sm:py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6">
                {{ $slot }}
            </div>
        </main>

        <footer class="mt-auto border-t border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 py-4 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 dark:text-slate-400">
                <p>{{ $siteSettings->resolvedCopyright() }}</p>
                <div class="flex items-center gap-3">
                    <a href="{{ route('legal.privacy') }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 hover:underline">Kebijakan Privasi</a>
                    <span aria-hidden="true">&bull;</span>
                    <a href="{{ route('legal.data-deletion') }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 hover:underline">Hapus Data</a>
                </div>
            </div>
        </footer>

        <x-loading-overlay />

        @livewireScripts
        @stack('scripts')
    </body>
</html>
