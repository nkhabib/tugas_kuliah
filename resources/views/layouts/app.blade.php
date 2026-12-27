@php
    $currentUser = auth()->user();
    $navSections = \App\Support\AdminNavigation::sectionsFor($currentUser);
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
                    color-scheme: light;
                    --bg-page: #e9eef5;
                    --bg-surface: #f5f7fb;
                    --bg-modal: #f8fafc;
                    --bg-subtle: #e2e8f0;
                    --text-main: #0f172a;
                    --text-muted: #475569;
                    --border-color: #cbd5e1;
                    --accent: #4f46e5;
                    --accent-hover: #4338ca;
                    --accent-text: #f8fafc;
                    --accent-soft-bg: rgba(79, 70, 229, 0.12);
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
                    color-scheme: dark;
                    --bg-page: #0b1120;
                    --bg-surface: #111827;
                    --bg-modal: #1e293b;
                    --bg-subtle: #1e293b;
                    --text-main: #e2e8f0;
                    --text-muted: #94a3b8;
                    --border-color: #293548;
                    --accent: #6366f1;
                    --accent-hover: #4f46e5;
                    --accent-text: #f8fafc;
                    --accent-soft-bg: rgba(99, 102, 241, 0.18);
                    --danger-bg: #450a0a;
                    --danger-border: #7f1d1d;
                    --danger-text: #fca5a5;
                    --success-bg: #052e16;
                    --success-border: #14532d;
                    --success-text: #86efac;
                    --info-bg: #172554;
                    --info-border: #1e40af;
                    --info-text: #bfdbfe;
                }
                body {
                    margin: 0;
                    min-height: 100vh;
                    font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                    background: var(--bg-page);
                    color: var(--text-main);
                    -webkit-font-smoothing: antialiased;
                }
                a { color: inherit; text-decoration: none; }
                button { font: inherit; color: inherit; background: transparent; border: 0; }
                button:not(:disabled), [role="button"]:not([aria-disabled="true"]), a[href], select:not(:disabled), summary, input[type="checkbox"]:not(:disabled), input[type="radio"]:not(:disabled), input[type="date"]:not(:disabled), input[type="submit"]:not(:disabled), input[type="reset"]:not(:disabled) { cursor: pointer; }
                button:disabled, [role="button"][aria-disabled="true"], select:disabled, input:disabled { cursor: not-allowed; }
                .min-h-screen { min-height: 100vh; }
                .min-w-0 { min-width: 0; }
                .flex { display: flex; }
                .inline-flex { display: inline-flex; }
                .grid { display: grid; }
                .grid-cols-1 { grid-template-columns: repeat(1, minmax(0, 1fr)); }
                .hidden { display: none; }
                .flex-1 { flex: 1 1 0%; }
                .flex-col { flex-direction: column; }
                .flex-wrap { flex-wrap: wrap; }
                .items-center { align-items: center; }
                .items-start { align-items: flex-start; }
                .justify-center { justify-content: center; }
                .justify-between { justify-content: space-between; }
                .shrink-0 { flex-shrink: 0; }
                .gap-0\.5 { gap: 0.125rem; }
                .gap-1 { gap: 0.25rem; }
                .gap-1\.5 { gap: 0.375rem; }
                .gap-2 { gap: 0.5rem; }
                .gap-2\.5 { gap: 0.625rem; }
                .gap-3 { gap: 0.75rem; }
                .gap-4 { gap: 1rem; }
                .gap-5 { gap: 1.25rem; }
                .gap-6 { gap: 1.5rem; }
                .fixed { position: fixed; }
                .sticky { position: sticky; }
                .relative { position: relative; }
                .inset-0 { inset: 0; }
                .inset-y-0 { top: 0; bottom: 0; }
                .left-0 { left: 0; }
                .right-0 { right: 0; }
                .top-0 { top: 0; }
                .z-20 { z-index: 20; }
                .z-40 { z-index: 40; }
                .z-50 { z-index: 50; }
                .w-3\.5 { width: 0.875rem; }
                .w-4 { width: 1rem; }
                .w-5 { width: 1.25rem; }
                .w-7 { width: 1.75rem; }
                .w-8 { width: 2rem; }
                .w-56 { width: 14rem; }
                .w-64 { width: 16rem; }
                .w-full { width: 100%; }
                .h-3\.5 { height: 0.875rem; }
                .h-4 { height: 1rem; }
                .h-5 { height: 1.25rem; }
                .h-7 { height: 1.75rem; }
                .h-8 { height: 2rem; }
                .h-16 { height: 4rem; }
                .h-full { height: 100%; }
                .max-w-6xl { max-width: 72rem; }
                .mx-auto { margin-inline: auto; }
                .mt-0\.5 { margin-top: 0.125rem; }
                .mt-1\.5 { margin-top: 0.375rem; }
                .mt-2 { margin-top: 0.5rem; }
                .mb-1\.5 { margin-bottom: 0.375rem; }
                .mb-2 { margin-bottom: 0.5rem; }
                .mb-4 { margin-bottom: 1rem; }
                .p-1\.5 { padding: 0.375rem; }
                .p-2 { padding: 0.5rem; }
                .p-4 { padding: 1rem; }
                .p-5 { padding: 1.25rem; }
                .p-6 { padding: 1.5rem; }
                .px-2 { padding-inline: 0.5rem; }
                .px-2\.5 { padding-inline: 0.625rem; }
                .px-3 { padding-inline: 0.75rem; }
                .px-3\.5 { padding-inline: 0.875rem; }
                .px-4 { padding-inline: 1rem; }
                .px-5 { padding-inline: 1.25rem; }
                .px-6 { padding-inline: 1.5rem; }
                .py-0\.5 { padding-block: 0.125rem; }
                .py-1 { padding-block: 0.25rem; }
                .py-1\.5 { padding-block: 0.375rem; }
                .py-2 { padding-block: 0.5rem; }
                .py-2\.5 { padding-block: 0.625rem; }
                .py-3 { padding-block: 0.75rem; }
                .py-3\.5 { padding-block: 0.875rem; }
                .py-4 { padding-block: 1rem; }
                .overflow-y-auto { overflow-y: auto; }
                .truncate { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
                .rounded-lg { border-radius: 0.5rem; }
                .rounded-xl { border-radius: 0.75rem; }
                .rounded-full { border-radius: 9999px; }
                .border { border: 1px solid var(--border-color); }
                .border-r { border-right: 1px solid var(--border-color); }
                .border-b { border-bottom: 1px solid var(--border-color); }
                .border-t { border-top: 1px solid var(--border-color); }
                .text-\[11px\] { font-size: 0.6875rem; line-height: 1rem; }
                .text-xs { font-size: 0.75rem; line-height: 1rem; }
                .text-sm { font-size: 0.875rem; line-height: 1.25rem; }
                .text-base { font-size: 1rem; line-height: 1.5rem; }
                .text-2xl { font-size: 1.5rem; line-height: 2rem; }
                .font-medium { font-weight: 500; }
                .font-semibold { font-weight: 600; }
                .font-bold { font-weight: 700; }
                .uppercase { text-transform: uppercase; }
                .tracking-wider { letter-spacing: 0.05em; }
                .leading-tight { line-height: 1.25; }
                .text-left { text-align: left; }
                .opacity-65 { opacity: 0.65; }
                .cursor-pointer { cursor: pointer; }
                .cursor-default { cursor: default; }
                .shadow-sm { box-shadow: 0 1px 2px 0 rgb(0 0 0 / 0.05); }
                .shadow-lg { box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.12); }
                .ui-surface { background: var(--bg-surface); }
                .ui-subtle { background: var(--bg-subtle); color: var(--text-main); }
                .ui-text-main { color: var(--text-main); }
                .ui-muted { color: var(--text-muted); }
                .ui-list-item { background: var(--bg-subtle); border-color: var(--border-color); color: var(--text-main); }
                .ui-list-item-active { background: var(--accent-soft-bg); border-color: var(--accent); color: var(--text-main); }
                .ui-nav-active { background: var(--accent); color: var(--accent-text); }
                .ui-nav-item:hover { background: var(--bg-subtle); color: var(--text-main); }
                .ui-icon-btn { background: var(--bg-surface); color: var(--text-main); border-color: var(--border-color); }
                .ui-icon-btn:hover { background: var(--bg-subtle); }
                .ui-input {
                    width: 100%;
                    padding: 0.55rem 0.75rem;
                    border-radius: 0.5rem;
                    border: 1px solid var(--border-color);
                    background: var(--bg-page);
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
                .ui-btn-danger {
                    background: #dc2626;
                    color: #f8fafc;
                    border: 1px solid transparent;
                    cursor: pointer;
                }
                .ui-btn-danger:hover { background: #b91c1c; }
                .overflow-x-auto { overflow-x: auto; }
                .ui-alert-error { background: var(--danger-bg); border-color: var(--danger-border); color: var(--danger-text); }
                .ui-alert-success { background: var(--success-bg); border-color: var(--success-border); color: var(--success-text); }
                .ui-alert-info { background: var(--info-bg); border-color: var(--info-border); color: var(--info-text); }
                .ui-error-text { color: var(--danger-text); font-size: 0.75rem; margin-top: 0.375rem; }
                .ui-backdrop { background: rgb(0 0 0 / 0.45); }
                .ui-modal-backdrop { background: rgb(2 6 23 / 0.75); backdrop-filter: blur(4px); }
                .ui-modal-panel { background: var(--bg-modal); border: 1px solid var(--border-color); box-shadow: 0 25px 50px -12px rgb(0 0 0 / 0.45); }
                html.dark .ui-modal-backdrop { background: rgb(0 0 0 / 0.82); }
                html.dark .ui-modal-panel { border-color: #475569; box-shadow: 0 25px 50px -12px rgb(0 0 0 / 0.7), 0 0 0 1px rgb(255 255 255 / 0.1); }
                .ui-loading-overlay { position: fixed; inset: 0; z-index: 9999; align-items: center; justify-content: center; background: rgb(2 6 23 / 0.35); backdrop-filter: blur(2px); }
                .ui-loading-card { display: flex; flex-direction: column; align-items: center; gap: 0.75rem; border-radius: 1rem; border: 1px solid var(--border-color); background: var(--bg-modal); padding: 1.25rem 1.75rem; box-shadow: 0 25px 50px -12px rgb(0 0 0 / 0.25); }
                .ui-loading-spinner { width: 2.25rem; height: 2.25rem; border-radius: 9999px; border: 3px solid rgb(99 102 241 / 0.25); border-top-color: var(--accent); animation: ui-spin 0.75s linear infinite; }
                @keyframes ui-spin { to { transform: rotate(360deg); } }
                @media (min-width: 640px) {
                    .sm\:inline { display: inline; }
                    .sm\:flex { display: flex; }
                    .sm\:p-6 { padding: 1.5rem; }
                    .sm\:px-6 { padding-inline: 1.5rem; }
                }
                @media (min-width: 768px) {
                    .md\:grid-cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
                    .md\:grid-cols-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
                }
                @media (min-width: 1024px) {
                    .lg\:hidden { display: none; }
                    .lg\:flex { display: flex; }
                    .lg\:fixed { position: fixed; }
                    .lg\:pl-64 { padding-left: 16rem; }
                    .lg\:grid-cols-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
                    .lg\:col-span-2 { grid-column: span 2 / span 2; }
                }
            </style>
        @endif

        @livewireStyles
    </head>
    <body
        x-data="{ sidebarOpen: false }"
        x-on:keydown.escape.window="sidebarOpen = false"
        class="min-h-screen bg-[#e9eef5] text-slate-900 dark:bg-slate-950 dark:text-slate-200 antialiased"
    >
        {{-- Desktop Sidebar --}}
        <div class="hidden lg:flex lg:fixed lg:inset-y-0 lg:left-0 lg:z-30">
            <x-admin.sidebar :user="$currentUser" :sections="$navSections" />
        </div>

        {{-- Mobile Sidebar Drawer --}}
        <div x-show="sidebarOpen" x-cloak class="fixed inset-0 z-50 lg:hidden flex">
            <div
                x-on:click="sidebarOpen = false"
                class="ui-backdrop fixed inset-0 bg-slate-950/50"
                aria-hidden="true"
            ></div>
            <div class="relative z-10 h-full">
                <x-admin.sidebar :user="$currentUser" :sections="$navSections" :mobile="true" />
            </div>
        </div>

        {{-- Main Content Shell --}}
        <div class="min-h-screen flex flex-col lg:pl-64">
            <x-admin.topbar :title="$title ?? 'Dashboard'" :user="$currentUser" />

            <main class="flex-1 p-4 sm:p-6">
                <div class="max-w-6xl mx-auto">
                    {{ $slot }}
                </div>
            </main>
        </div>

        <x-loading-overlay />

        @livewireScripts
    </body>
</html>
