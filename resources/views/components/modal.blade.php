@props([
    'id' => 'modal-dialog',
    'title',
    'subtitle' => null,
    'maxWidth' => 'max-w-lg',
    'closeAction' => 'closeModal',
])

<div
    class="ui-modal-backdrop fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 dark:bg-black/80 backdrop-blur-sm p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $id }}-title"
    wire:click.self="{{ $closeAction }}"
>
    <div {{ $attributes->merge([
        'class' => 'ui-modal-panel w-full '.$maxWidth.' max-h-[90vh] flex flex-col rounded-xl border border-slate-300 dark:border-slate-600/80 bg-[#f8fafc] dark:bg-slate-800 ring-1 ring-slate-900/10 dark:ring-white/10 shadow-2xl shadow-slate-900/30 dark:shadow-black/60 overflow-hidden',
    ]) }}>
        <div class="flex items-start justify-between gap-4 border-b border-slate-300/90 dark:border-slate-700 bg-slate-100/80 dark:bg-slate-900/50 px-6 py-4">
            <div class="min-w-0">
                <h2 id="{{ $id }}-title" class="text-base font-semibold ui-text-main text-slate-900 dark:text-slate-100">
                    {{ $title }}
                </h2>
                @if ($subtitle)
                    <p class="mt-0.5 text-xs ui-muted text-slate-600 dark:text-slate-400">
                        {{ $subtitle }}
                    </p>
                @endif
            </div>

            <button
                type="button"
                wire:click="{{ $closeAction }}"
                class="rounded-lg p-1.5 text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100 hover:bg-slate-200 dark:hover:bg-slate-700 transition cursor-pointer"
                aria-label="Tutup dialog"
            >
                <x-admin.icon name="close" class="w-5 h-5" />
            </button>
        </div>

        <div class="overflow-y-auto px-6 py-5">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-300/90 dark:border-slate-700 bg-slate-100/80 dark:bg-slate-900/50 px-6 py-3.5">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>
