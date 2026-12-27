@php
    $brandName = $siteSettings->site_name ?? 'Portal Editorial';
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

        <title>{{ isset($title) ? $title.' - '.$brandName : 'Admin Panel - '.$brandName }}</title>

        <x-theme-script />

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @else
            <style>
                *, *::before, *::after { box-sizing: border-box; }
                [x-cloak] { display: none !important; }
                :root {
                    --bg-page: #e9eef5;
                    --bg-surface: #f5f7fb;
                    --bg-subtle: #e2e8f0;
                    --text-main: #0f172a;
                    --text-muted: #475569;
                    --border-color: #cbd5e1;
                    --accent: #4f46e5;
                    --accent-hover: #4338ca;
                    --accent-text: #f8fafc;
                    --danger-bg: #fef2f2;
                    --danger-border: #fecaca;
                    --danger-text: #b91c1c;
                    --success-bg: #ecfdf5;
                    --success-border: #a7f3d0;
                    --success-text: #047857;
                    --info-bg: #eff6ff;
                    --info-border: #bfdbfe;
                    --info-text: #1d4ed8;
                }
                html.dark {
                    --bg-page: #0b1120;
                    --bg-surface: #111827;
                    --bg-subtle: #1e293b;
                    --text-main: #e2e8f0;
                    --text-muted: #94a3b8;
                    --border-color: #293548;
                    --accent: #6366f1;
                    --accent-hover: #4f46e5;
                    --accent-text: #f8fafc;
                    --danger-bg: #450a0a;
                    --danger-border: #7f1d1d;
                    --danger-text: #fca5a5;
                    --success-bg: #052e16;
                    --success-border: #14532d;
                    --success-text: #86efac;
                    --info-bg: #172554;
                    --info-border: #1e3a8a;
                    --info-text: #93c5fd;
                }
                body {
                    margin: 0;
                    min-height: 100vh;
                    font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                    background: var(--bg-page);
                    color: var(--text-main);
                    -webkit-font-smoothing: antialiased;
                }
                .min-h-screen { min-height: 100vh; }
                .flex { display: flex; }
                .inline-flex { display: inline-flex; }
                .grid { display: grid; }
                .flex-col { flex-direction: column; }
                .items-center { align-items: center; }
                .justify-center { justify-content: center; }
                .justify-between { justify-content: space-between; }
                .gap-1\.5 { gap: 0.375rem; }
                .gap-2 { gap: 0.5rem; }
                .gap-3 { gap: 0.75rem; }
                .gap-4 { gap: 1rem; }
                .gap-5 { gap: 1.25rem; }
                .w-full { width: 100%; }
                .max-w-md { max-width: 28rem; }
                .p-4 { padding: 1rem; }
                .p-6 { padding: 1.5rem; }
                .p-8 { padding: 2rem; }
                .px-3 { padding-inline: 0.75rem; }
                .px-3\.5 { padding-inline: 0.875rem; }
                .px-4 { padding-inline: 1rem; }
                .py-1 { padding-block: 0.25rem; }
                .py-2 { padding-block: 0.5rem; }
                .py-2\.5 { padding-block: 0.625rem; }
                .pt-1 { padding-top: 0.25rem; }
                .pt-4 { padding-top: 1rem; }
                .mt-1 { margin-top: 0.25rem; }
                .mt-1\.5 { margin-top: 0.375rem; }
                .mt-4 { margin-top: 1rem; }
                .mt-6 { margin-top: 1.5rem; }
                .mb-1\.5 { margin-bottom: 0.375rem; }
                .mb-4 { margin-bottom: 1rem; }
                .mb-6 { margin-bottom: 1.5rem; }
                .rounded-md { border-radius: 0.375rem; }
                .rounded-lg { border-radius: 0.5rem; }
                .rounded-xl { border-radius: 0.75rem; }
                .rounded-full { border-radius: 9999px; }
                .border { border: 1px solid var(--border-color); }
                .border-t { border-top: 1px solid var(--border-color); }
                .text-xs { font-size: 0.75rem; line-height: 1rem; }
                .text-sm { font-size: 0.875rem; line-height: 1.25rem; }
                .text-xl { font-size: 1.25rem; line-height: 1.75rem; }
                .font-medium { font-weight: 500; }
                .font-semibold { font-weight: 600; }
                .text-center { text-align: center; }
                .leading-relaxed { line-height: 1.625; }
                button:not(:disabled), [role="button"]:not([aria-disabled="true"]), a[href], select:not(:disabled), summary, input[type="checkbox"]:not(:disabled), input[type="radio"]:not(:disabled), input[type="date"]:not(:disabled), input[type="submit"]:not(:disabled), input[type="reset"]:not(:disabled) { cursor: pointer; }
                button:disabled, [role="button"][aria-disabled="true"], select:disabled, input:disabled { opacity: 0.6; cursor: not-allowed; }
                .shadow-sm { box-shadow: 0 1px 2px 0 rgb(0 0 0 / 0.06); }
                .ui-surface { background: var(--bg-surface); }
                .ui-subtle { background: var(--bg-subtle); }
                .ui-muted { color: var(--text-muted); }
                .ui-input {
                    width: 100%;
                    padding: 0.55rem 0.75rem;
                    border-radius: 0.5rem;
                    border: 1px solid var(--border-color);
                    background: var(--bg-surface);
                    color: var(--text-main);
                    font-size: 0.875rem;
                }
                .ui-input:focus { outline: 2px solid var(--accent); outline-offset: 1px; }
                .ui-btn-primary {
                    background: var(--accent);
                    color: var(--accent-text);
                    border: 1px solid transparent;
                    cursor: pointer;
                }
                .ui-btn-primary:hover { background: var(--accent-hover); }
                .ui-btn-secondary {
                    background: var(--bg-subtle);
                    color: var(--text-main);
                    border: 1px solid var(--border-color);
                    cursor: pointer;
                }
                .ui-btn-ghost {
                    background: transparent;
                    color: var(--text-muted);
                    border: none;
                    cursor: pointer;
                    padding: 0;
                }
                .ui-btn-ghost:hover { color: var(--text-main); text-decoration: underline; }
                .ui-alert-error { background: var(--danger-bg); border-color: var(--danger-border); color: var(--danger-text); }
                .ui-alert-success { background: var(--success-bg); border-color: var(--success-border); color: var(--success-text); }
                .ui-alert-info { background: var(--info-bg); border-color: var(--info-border); color: var(--info-text); }
                .ui-error-text { color: var(--danger-text); font-size: 0.75rem; margin-top: 0.375rem; }
                .ui-loading-overlay { position: fixed; inset: 0; z-index: 9999; align-items: center; justify-content: center; background: rgb(2 6 23 / 0.35); backdrop-filter: blur(2px); }
                .ui-loading-card { display: flex; flex-direction: column; align-items: center; gap: 0.75rem; border-radius: 1rem; border: 1px solid var(--border-color); background: var(--bg-surface); padding: 1.25rem 1.75rem; box-shadow: 0 25px 50px -12px rgb(0 0 0 / 0.25); }
                .ui-loading-spinner { width: 2.25rem; height: 2.25rem; border-radius: 9999px; border: 3px solid rgb(99 102 241 / 0.25); border-top-color: var(--accent); animation: ui-spin 0.75s linear infinite; }
                @keyframes ui-spin { to { transform: rotate(360deg); } }
                a { color: inherit; text-decoration: none; }
            </style>
        @endif

        @livewireStyles
    </head>
    <body class="min-h-screen bg-[#e9eef5] text-slate-900 dark:bg-slate-950 dark:text-slate-200 antialiased">
        <main class="min-h-screen flex flex-col items-center justify-center p-4 sm:p-6">
            <div class="w-full max-w-md">
                {{ $slot }}
            </div>
        </main>

        <x-loading-overlay />

        @livewireScripts
        @stack('scripts')
    </body>
</html>
