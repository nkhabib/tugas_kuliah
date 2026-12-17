@props([
    'type' => 'button',
    'variant' => 'primary',
    'loadingTarget' => null,
])

@php
    $variantClasses = match ($variant) {
        'secondary' => 'ui-btn-secondary bg-slate-100 dark:bg-zinc-800 text-slate-900 dark:text-zinc-100 border border-slate-300 dark:border-zinc-700 hover:bg-slate-200 dark:hover:bg-zinc-700 px-4 py-2.5 rounded-lg text-sm font-medium',
        'ghost' => 'ui-btn-ghost bg-transparent text-slate-600 dark:text-zinc-400 hover:text-slate-900 dark:hover:text-zinc-100 text-sm font-medium',
        default => 'ui-btn-primary bg-slate-900 dark:bg-zinc-100 text-white dark:text-zinc-900 hover:bg-slate-800 dark:hover:bg-white px-4 py-2.5 rounded-lg text-sm font-medium',
    };
@endphp

<button
    type="{{ $type }}"
    {{ $attributes->merge([
        'class' => 'inline-flex items-center justify-center gap-2 transition disabled:opacity-60 disabled:cursor-not-allowed '.$variantClasses,
    ]) }}
    @if ($loadingTarget)
        wire:loading.attr="disabled"
        wire:target="{{ $loadingTarget }}"
    @endif
>
    @if ($loadingTarget)
        <span wire:loading.remove wire:target="{{ $loadingTarget }}">
            {{ $slot }}
        </span>
        <span wire:loading wire:target="{{ $loadingTarget }}">
            Memproses...
        </span>
    @else
        {{ $slot }}
    @endif
</button>
