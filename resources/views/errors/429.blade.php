<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>Terlalu Banyak Permintaan - 429</title>
        <x-theme-script />
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css'])
        @else
            <style>
                body { margin: 0; font-family: ui-sans-serif, system-ui, sans-serif; background: #e9eef5; color: #0f172a; }
                html.dark body { background: #0b1120; color: #e2e8f0; }
            </style>
        @endif
    </head>
    <body class="min-h-screen flex items-center justify-center bg-[#e9eef5] dark:bg-slate-950 text-slate-900 dark:text-slate-100 p-4 antialiased">
        <main class="w-full max-w-md rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-8 text-center shadow-lg">
            <div class="mx-auto mb-4 inline-flex h-14 w-14 items-center justify-center rounded-2xl bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 font-bold text-lg">
                429
            </div>

            <h1 class="text-xl font-bold tracking-tight text-slate-900 dark:text-slate-50">
                Terlalu Banyak Permintaan
            </h1>

            <p class="mt-2.5 text-sm leading-relaxed text-slate-600 dark:text-slate-400">
                Anda telah mencapai batas maksimal <strong>20 permintaan per menit</strong>.
                Silakan tunggu beberapa saat sebelum memuat ulang halaman.
            </p>

            <div class="mt-6 flex flex-wrap items-center justify-center gap-2.5">
                <a
                    href="{{ route('home') }}"
                    class="inline-flex items-center justify-center rounded-lg bg-indigo-600 dark:bg-indigo-500 px-4 py-2.5 text-sm font-medium text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition"
                >
                    Kembali ke Beranda
                </a>
                <button
                    type="button"
                    onclick="window.location.reload()"
                    class="inline-flex items-center justify-center rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-200/80 dark:bg-slate-800 px-4 py-2.5 text-sm font-medium text-slate-800 dark:text-slate-100 hover:bg-slate-300/70 dark:hover:bg-slate-700 transition cursor-pointer"
                >
                    Coba Lagi
                </button>
            </div>
        </main>
    </body>
</html>
