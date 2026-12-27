@php
    $statusCode = (string) ($code ?? '500');
    $variant = (string) ($variant ?? 'neutral');

    $accentClasses = match ($variant) {
        'danger' => 'bg-red-100 text-red-700 border-red-200 dark:bg-red-950/60 dark:text-red-300 dark:border-red-900/70',
        'warning' => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-900/70',
        'info' => 'bg-indigo-100 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-900/70',
        default => 'bg-slate-200 text-slate-700 border-slate-300 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
    };

    $siteName = 'Portal Editorial';
    try {
        $resolvedSettings = app(\App\Services\SiteSetting\SiteSettingContract::class)->get();
        $siteName = trim((string) ($resolvedSettings->site_name ?: $siteName));
    } catch (\Throwable) {
        // Keep safe fallback during database outages or maintenance mode.
    }

    $homeUrl = '/';
    try {
        $homeUrl = \Illuminate\Support\Facades\Route::has('home') ? route('home') : '/';
    } catch (\Throwable) {
        $homeUrl = '/';
    }

    $iconPaths = match ($icon ?? 'alert') {
        'lock' => '<path stroke-linecap="round" stroke-linejoin="round" d="M16 10V7a4 4 0 0 0-8 0v3m-2 0h12a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1Z" />',
        'shield' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4 6v6c0 5 3.5 8.5 8 9 4.5-.5 8-4 8-9V6l-8-3Zm-2.5 9.5 1.8 1.8 3.7-3.8" />',
        'search' => '<circle cx="11" cy="11" r="7" /><path stroke-linecap="round" stroke-linejoin="round" d="m20 20-3.5-3.5" />',
        'clock' => '<circle cx="12" cy="12" r="9" /><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2" />',
        'wrench' => '<path stroke-linecap="round" stroke-linejoin="round" d="M14.7 6.3a4 4 0 0 0-5.4 5.4l-5.8 5.8a1.5 1.5 0 1 0 2.1 2.1l5.8-5.8a4 4 0 0 0 5.4-5.4l-2.3 2.3-2.1-2.1 2.3-2.3Z" />',
        'ban' => '<circle cx="12" cy="12" r="9" /><path stroke-linecap="round" stroke-linejoin="round" d="m5.636 5.636 12.728 12.728" />',
        'server' => '<rect x="3" y="4" width="18" height="6" rx="1.5" /><rect x="3" y="14" width="18" height="6" rx="1.5" /><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 17h.01M11 7h6M11 17h6" />',
        'card' => '<rect x="2" y="5" width="20" height="14" rx="2" /><path stroke-linecap="round" stroke-linejoin="round" d="M2 10h20" />',
        default => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 2.2 18a2 2 0 0 0 1.7 3h16.2a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />',
    };

    $showBackButton = (bool) ($showBack ?? true);
    $showReloadButton = (bool) ($showReload ?? false);
    $primaryLabel = (string) ($primaryLabel ?? 'Kembali ke Beranda');
    $primaryUrl = (string) ($primaryUrl ?? $homeUrl);
    $hintText = $hint ?? null;
@endphp
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <meta name="theme-color" content="#4f46e5">
        <title>{{ $statusCode }} · {{ $title ?? 'Terjadi Kesalahan' }} - {{ $siteName }}</title>

        <x-theme-script />

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css'])
        @else
            <style>
                *, *::before, *::after { box-sizing: border-box; }
                :root { color-scheme: light; --bg: #e9eef5; --card: #f5f7fb; --border: #cbd5e1; --text: #0f172a; --muted: #475569; --accent: #4f46e5; --accent-hover: #4338ca; }
                html.dark { color-scheme: dark; --bg: #0b1120; --card: #0f172a; --border: #1e293b; --text: #f1f5f9; --muted: #94a3b8; --accent: #6366f1; --accent-hover: #4f46e5; }
                body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: var(--bg); color: var(--text); }
                a { text-decoration: none; }
                .err-card { width: 100%; max-width: 30rem; border-radius: 1.25rem; border: 1px solid var(--border); background: var(--card); padding: 2.25rem; text-align: center; box-shadow: 0 18px 40px -24px rgba(15, 23, 42, .35); }
                .err-badge { display: inline-flex; align-items: center; gap: .5rem; padding: .35rem .85rem; border-radius: 9999px; border: 1px solid var(--border); font-size: .8125rem; font-weight: 700; margin-bottom: 1.25rem; }
                .err-title { margin: 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; }
                .err-desc { margin: .75rem 0 0; font-size: .925rem; line-height: 1.65; color: var(--muted); }
                .err-actions { margin-top: 1.75rem; display: flex; flex-wrap: wrap; gap: .625rem; justify-content: center; }
                .err-btn { display: inline-flex; align-items: center; justify-content: center; padding: .625rem 1.15rem; border-radius: .6rem; font-size: .875rem; font-weight: 600; cursor: pointer; border: 1px solid var(--border); background: transparent; color: var(--text); }
                .err-btn-primary { background: var(--accent); border-color: var(--accent); color: #f8fafc; }
                .err-btn-primary:hover { background: var(--accent-hover); }
                .err-foot { margin-top: 1.75rem; padding-top: 1.25rem; border-top: 1px solid var(--border); font-size: .75rem; color: var(--muted); }
            </style>
        @endif
    </head>
    <body class="relative min-h-screen flex items-center justify-center bg-[#e9eef5] dark:bg-slate-950 text-slate-900 dark:text-slate-100 p-4 sm:p-6 antialiased overflow-x-hidden">
        {{-- Subtle ambient accent backdrop --}}
        <div
            aria-hidden="true"
            class="pointer-events-none fixed inset-0 -z-10 bg-[radial-gradient(circle_at_50%_20%,rgba(99,102,241,0.12),transparent_55%)] dark:bg-[radial-gradient(circle_at_50%_20%,rgba(99,102,241,0.18),transparent_55%)]"
        ></div>

        <main class="err-card w-full max-w-lg rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-7 sm:p-10 text-center shadow-xl shadow-slate-900/10 dark:shadow-black/40">
            {{-- Icon & HTTP Code Pill --}}
            <div class="mb-5 flex flex-col items-center gap-3">
                <div class="inline-flex h-16 w-16 items-center justify-center rounded-2xl border {{ $accentClasses }}">
                    <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        {!! $iconPaths !!}
                    </svg>
                </div>

                <span class="err-badge inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-bold uppercase tracking-wider {{ $accentClasses }}">
                    Error {{ $statusCode }}
                </span>
            </div>

            <h1 class="err-title text-2xl sm:text-[1.65rem] font-extrabold tracking-tight text-slate-900 dark:text-slate-50">
                {{ $title ?? 'Terjadi Kesalahan' }}
            </h1>

            <p class="err-desc mt-3 text-sm sm:text-[15px] leading-relaxed text-slate-600 dark:text-slate-400">
                {{ $message ?? 'Maaf, permintaan Anda tidak dapat diproses saat ini.' }}
            </p>

            @if ($hintText)
                <p class="mt-4 rounded-xl border border-slate-300/70 dark:border-slate-800 bg-slate-200/50 dark:bg-slate-800/50 px-4 py-2.5 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                    {{ $hintText }}
                </p>
            @endif

            <div class="err-actions mt-7 flex flex-wrap items-center justify-center gap-2.5">
                <a
                    href="{{ $primaryUrl }}"
                    class="err-btn err-btn-primary inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-indigo-600 dark:bg-indigo-500 px-5 py-2.5 text-sm font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition shadow-sm"
                >
                    {{ $primaryLabel }}
                </a>

                @if ($showReloadButton)
                    <button
                        type="button"
                        onclick="window.location.reload()"
                        class="err-btn inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-200/80 dark:bg-slate-800 px-4 py-2.5 text-sm font-medium text-slate-800 dark:text-slate-100 hover:bg-slate-300/70 dark:hover:bg-slate-700 transition cursor-pointer"
                    >
                        Muat Ulang
                    </button>
                @endif

                @if ($showBackButton)
                    <button
                        type="button"
                        onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '{{ $homeUrl }}'; }"
                        class="err-btn inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-200/80 dark:bg-slate-800 px-4 py-2.5 text-sm font-medium text-slate-800 dark:text-slate-100 hover:bg-slate-300/70 dark:hover:bg-slate-700 transition cursor-pointer"
                    >
                        Halaman Sebelumnya
                    </button>
                @endif
            </div>

            <footer class="err-foot mt-8 pt-5 border-t border-slate-300/70 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 dark:text-slate-400">
                <span class="font-medium text-slate-700 dark:text-slate-300">{{ $siteName }}</span>
                <span class="font-mono">HTTP {{ $statusCode }}</span>
            </footer>
        </main>
    </body>
</html>
