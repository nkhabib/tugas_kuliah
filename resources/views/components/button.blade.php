@props([
    'type' => 'button',
    'variant' => 'primary',
    'loadingTarget' => null,
])

@php
    $variantClasses = match ($variant) {
        'secondary' => 'ui-btn-secondary bg-slate-200/80 dark:bg-slate-800 text-slate-800 dark:text-slate-100 border border-slate-300 dark:border-slate-700 hover:bg-slate-300/70 dark:hover:bg-slate-700 px-4 py-2.5 rounded-lg text-sm font-medium',
        'danger' => 'ui-btn-danger bg-red-600 dark:bg-red-500 text-slate-50 hover:bg-red-700 dark:hover:bg-red-400 px-4 py-2.5 rounded-lg text-sm font-medium',
        'ghost' => 'ui-btn-ghost bg-transparent text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300 text-sm font-medium',
        default => 'ui-btn-primary bg-indigo-600 dark:bg-indigo-500 text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 px-4 py-2.5 rounded-lg text-sm font-medium',
    };
@endphp

<button
    type="{{ $type }}"
    {{ $attributes->merge([
        'class' => 'inline-flex items-center justify-center gap-2 whitespace-nowrap cursor-pointer transition disabled:opacity-60 disabled:cursor-not-allowed '.$variantClasses,
    ]) }}
    @if ($loadingTarget)
        wire:loading.attr="disabled"
        wire:target="{{ $loadingTarget }}"
    @endif
>
    @if ($loadingTarget)
        <span wire:loading.remove wire:target="{{ $loadingTarget }}" class="inline-flex items-center justify-center gap-2 whitespace-nowrap">
            {{ $slot }}
        </span>
        <span wire:loading wire:target="{{ $loadingTarget }}" class="whitespace-nowrap">
            Memproses...
        </span>
    @else
        {{ $slot }}
    @endif
</button>
