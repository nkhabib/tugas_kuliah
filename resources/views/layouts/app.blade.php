<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' - Portal Editorial' : 'Admin Panel - Portal Editorial' }}</title>

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @else
            <style>
                *, *::before, *::after { box-sizing: border-box; }
                :root {
                    --bg-page: #f8fafc;
                    --bg-surface: #ffffff;
                    --bg-subtle: #f1f5f9;
                    --text-main: #0f172a;
                    --text-muted: #475569;
                    --border-color: #e2e8f0;
                    --accent: #1e293b;
                    --accent-hover: #0f172a;
                    --accent-text: #ffffff;
                }
                @media (prefers-color-scheme: dark) {
                    :root {
                        --bg-page: #09090b;
                        --bg-surface: #18181b;
                        --bg-subtle: #27272a;
                        --text-main: #f4f4f5;
                        --text-muted: #a1a1aa;
                        --border-color: #27272a;
                        --accent: #f4f4f5;
                        --accent-hover: #ffffff;
                        --accent-text: #09090b;
                    }
                }
                body {
                    margin: 0;
                    min-height: 100vh;
                    font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                    background: var(--bg-page);
                    color: var(--text-main);
                }
                .min-h-screen { min-height: 100vh; }
                .max-w-4xl { max-width: 56rem; margin-inline: auto; }
                .flex { display: flex; }
                .flex-col { flex-direction: column; }
                .flex-wrap { flex-wrap: wrap; }
                .inline-flex { display: inline-flex; }
                .items-center { align-items: center; }
                .justify-between { justify-content: space-between; }
                .gap-3 { gap: 0.75rem; }
                .gap-4 { gap: 1rem; }
                .p-6 { padding: 1.5rem; }
                .px-4 { padding-inline: 1rem; }
                .py-2 { padding-block: 0.5rem; }
                .py-1 { padding-block: 0.25rem; }
                .px-3 { padding-inline: 0.75rem; }
                .mb-4 { margin-bottom: 1rem; }
                .rounded-xl { border-radius: 0.75rem; }
                .rounded-full { border-radius: 9999px; }
                .rounded-lg { border-radius: 0.5rem; }
                .border { border: 1px solid var(--border-color); }
                .ui-surface { background: var(--bg-surface); }
                .ui-subtle { background: var(--bg-subtle); }
                .ui-muted { color: var(--text-muted); }
                .ui-btn-secondary {
                    background: var(--bg-subtle);
                    color: var(--text-main);
                    border: 1px solid var(--border-color);
                    cursor: pointer;
                }
                .text-xs { font-size: 0.75rem; }
                .text-sm { font-size: 0.875rem; }
                .text-xl { font-size: 1.25rem; }
                .font-medium { font-weight: 500; }
                .font-semibold { font-weight: 600; }
            </style>
        @endif

        @livewireStyles
    </head>
    <body class="min-h-screen bg-slate-50 text-slate-900 dark:bg-zinc-950 dark:text-zinc-100 antialiased">
        <main class="max-w-4xl mx-auto p-6">
            {{ $slot }}
        </main>

        @livewireScripts
    </body>
</html>
