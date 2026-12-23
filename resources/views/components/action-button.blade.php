@props([
    'icon',
    'label',
    'variant' => 'neutral',
    'type' => 'button',
    'href' => null,
    'navigate' => true,
])

@php
    $tooltipId = 'tooltip-'.substr(md5($label.'-'.$icon.'-'.uniqid('', true)), 0, 10);

    $variantClasses = match ($variant) {
        'activate' => 'border-emerald-300/80 dark:border-emerald-800/80 bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 focus-visible:ring-emerald-500',
        'deactivate' => 'border-amber-300/80 dark:border-amber-800/80 bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 hover:bg-amber-100 dark:hover:bg-amber-900/60 focus-visible:ring-amber-500',
        'edit' => 'border-slate-300 dark:border-slate-700 bg-slate-200/70 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:border-indigo-400 hover:bg-indigo-50 hover:text-indigo-700 dark:hover:border-indigo-500 dark:hover:bg-indigo-950/60 dark:hover:text-indigo-300 focus-visible:ring-indigo-500',
        'danger' => 'border-red-300/80 dark:border-red-900/80 bg-red-50 dark:bg-red-950/50 text-red-700 dark:text-red-300 hover:bg-red-100 dark:hover:bg-red-900/60 focus-visible:ring-red-500',
        default => 'border-slate-300 dark:border-slate-700 bg-slate-200/70 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-300/70 dark:hover:bg-slate-700 focus-visible:ring-indigo-500',
    };
@endphp

<div
    class="inline-flex"
    {{ $attributes->only('wire:key') }}
    x-data="{
        open: false,
        x: 0,
        y: 0,
        below: false,
        show(el) {
            const rect = el.getBoundingClientRect();
            const margin = 80;
            this.below = rect.top < 44;
            this.x = Math.min(Math.max(rect.left + rect.width / 2, margin), window.innerWidth - margin);
            this.y = this.below ? rect.bottom + 8 : rect.top - 8;
            this.open = true;
        },
        hide() {
            this.open = false;
        },
    }"
    x-on:click="hide()"
    x-on:scroll.window="hide()"
    x-on:resize.window="hide()"
    x-on:keydown.escape.window="hide()"
>
    @if ($href)
        <a
            href="{{ $href }}"
            @if ($navigate) wire:navigate @endif
            aria-label="{{ $label }}"
            x-bind:aria-describedby="open ? '{{ $tooltipId }}' : null"
            x-on:mouseenter="show($el)"
            x-on:mouseleave="hide()"
            x-on:focus="show($el)"
            x-on:blur="hide()"
            {{ $attributes->except('wire:key')->merge([
                'class' => 'inline-flex h-8 w-8 items-center justify-center rounded-lg border cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-1 dark:focus-visible:ring-offset-slate-900 '.$variantClasses,
            ]) }}
        >
            <x-admin.icon :name="$icon" class="w-4 h-4" />
        </a>
    @else
        <button
            type="{{ $type }}"
            aria-label="{{ $label }}"
            x-bind:aria-describedby="open ? '{{ $tooltipId }}' : null"
            x-on:mouseenter="show($el)"
            x-on:mouseleave="hide()"
            x-on:focus="show($el)"
            x-on:blur="hide()"
            {{ $attributes->except('wire:key')->merge([
                'class' => 'inline-flex h-8 w-8 items-center justify-center rounded-lg border cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-1 dark:focus-visible:ring-offset-slate-900 disabled:opacity-50 disabled:cursor-not-allowed '.$variantClasses,
            ]) }}
        >
            <x-admin.icon :name="$icon" class="w-4 h-4" />
        </button>
    @endif

    <span
        id="{{ $tooltipId }}"
        role="tooltip"
        x-show="open"
        x-cloak
        x-transition.opacity.duration.120ms
        x-bind:style="`left: ${x}px; top: ${y}px; transform: translate(-50%, ${below ? '0%' : '-100%'});`"
        class="pointer-events-none fixed z-60 whitespace-nowrap rounded-md border border-slate-700/80 dark:border-slate-500/70 bg-slate-900 dark:bg-slate-700 px-2.5 py-1 text-xs font-medium text-slate-50 shadow-lg shadow-slate-950/30 dark:shadow-black/50"
    >
        {{ $label }}
    </span>
</div>
