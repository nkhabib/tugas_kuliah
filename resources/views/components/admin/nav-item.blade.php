@props([
    'label',
    'route' => null,
    'active' => false,
    'icon' => 'home',
    'badge' => null,
])

@php
    $baseClass = 'flex items-center justify-between gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition';
    $stateClass = $active
        ? 'ui-nav-active bg-indigo-600 text-slate-50 dark:bg-indigo-500 dark:text-slate-50'
        : 'ui-nav-item text-slate-600 hover:bg-slate-200/70 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100';
@endphp

@if ($route)
    <a
        href="{{ route($route) }}"
        wire:navigate
        {{ $attributes->merge(['class' => $baseClass.' '.$stateClass]) }}
        @if ($active) aria-current="page" @endif
    >
        <span class="flex items-center gap-2.5">
            <x-admin.icon :name="$icon" class="w-4 h-4" />
            <span>{{ $label }}</span>
        </span>
        @if ($badge)
            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums {{ $active
                ? 'bg-white/20 text-white'
                : (is_numeric($badge)
                    ? 'bg-amber-500/20 text-amber-800 dark:bg-amber-500/25 dark:text-amber-300'
                    : 'ui-subtle bg-slate-200/70 dark:bg-slate-700 text-slate-600 dark:text-slate-300') }}">
                {{ $badge }}
            </span>
        @endif
    </a>
@else
    <span
        {{ $attributes->merge(['class' => $baseClass.' opacity-65 cursor-default text-slate-500 dark:text-slate-400']) }}
        aria-disabled="true"
    >
        <span class="flex items-center gap-2.5">
            <x-admin.icon :name="$icon" class="w-4 h-4" />
            <span>{{ $label }}</span>
        </span>
        @if ($badge)
            <span class="rounded-full px-2 py-0.5 text-[11px] font-medium ui-subtle bg-slate-200/60 dark:bg-slate-800 text-slate-600 dark:text-slate-400">
                {{ $badge }}
            </span>
        @endif
    </span>
@endif
