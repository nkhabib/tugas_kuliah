@props([
    'label',
    'value',
    'hint' => null,
    'badge' => null,
])

<div {{ $attributes->merge(['class' => 'ui-surface rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-5 shadow-sm']) }}>
    <div class="flex items-center justify-between gap-2">
        <p class="text-xs font-medium uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400">
            {{ $label }}
        </p>
        @if ($badge)
            <x-badge variant="accent">{{ $badge }}</x-badge>
        @endif
    </div>

    <p class="mt-2 text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
        {{ $value }}
    </p>

    @if ($hint)
        <p class="mt-1.5 text-xs ui-muted text-slate-600 dark:text-slate-400">
            {{ $hint }}
        </p>
    @endif
</div>
