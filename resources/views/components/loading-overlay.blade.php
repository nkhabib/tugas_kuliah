@props([
    'message' => 'Memproses...',
])

<div
    id="global-loading-overlay"
    role="status"
    aria-live="polite"
    aria-hidden="true"
    data-loading-overlay
    class="ui-loading-overlay fixed inset-0 z-[9999] hidden items-center justify-center bg-slate-950/35 dark:bg-black/55 backdrop-blur-[2px] p-4"
>
    <div class="ui-loading-card flex flex-col items-center gap-3 rounded-2xl border border-slate-300/90 dark:border-slate-600/80 bg-[#f8fafc] dark:bg-slate-800 px-7 py-5 shadow-2xl shadow-slate-900/25 dark:shadow-black/60">
        <span
            class="ui-loading-spinner h-9 w-9 rounded-full border-[3px] border-indigo-200 dark:border-indigo-900/80 border-t-indigo-600 dark:border-t-indigo-400 animate-spin"
            aria-hidden="true"
        ></span>
        <p class="text-sm font-semibold ui-text-main text-slate-800 dark:text-slate-100 whitespace-nowrap">
            {{ $message }}
        </p>
    </div>
</div>
