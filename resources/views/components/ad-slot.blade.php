@props([
    'variant' => 'banner',
    'label' => 'Ruang Iklan',
    'sizeHint' => null,
    'description' => null,
])

@php
    $variantClasses = match ($variant) {
        'topbar' => 'min-h-[44px] px-3 py-1.5 flex-row items-center justify-center gap-2',
        'banner' => 'min-h-[96px] sm:min-h-[120px] px-5 py-6 flex-col items-center justify-center gap-1.5',
        'sidebar-vertical' => 'min-h-[240px] lg:min-h-[520px] px-4 py-6 flex-col items-center justify-center gap-2',
        'sidebar-box' => 'min-h-[220px] px-4 py-6 flex-col items-center justify-center gap-2',
        default => 'min-h-[96px] px-4 py-5 flex-col items-center justify-center gap-1.5',
    };

    $resolvedHint = $sizeHint ?? match ($variant) {
        'topbar' => 'Slot Header',
        'banner' => '970 × 120 / 1200 × 120',
        'sidebar-vertical' => '160 × 600',
        'sidebar-box' => '300 × 250',
        default => null,
    };
@endphp

<aside
    role="complementary"
    aria-label="{{ $label }}"
    {{ $attributes->merge([
        'class' => "pub-ad flex rounded-xl border border-dashed border-slate-300 dark:border-slate-700 bg-[#f5f7fb]/85 dark:bg-slate-900/70 text-center text-slate-500 dark:text-slate-400 transition {$variantClasses}",
    ]) }}
>
    <div class="inline-flex items-center gap-1.5">
        <x-admin.icon name="megaphone" class="w-3.5 h-3.5 text-slate-400 dark:text-slate-500" />
        <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
            {{ $label }}
        </span>
    </div>

    @if ($variant !== 'topbar')
        @if ($description)
            <p class="text-xs text-slate-500 dark:text-slate-400 max-w-[200px] leading-relaxed">
                {{ $description }}
            </p>
        @endif

        @if ($resolvedHint)
            <span class="inline-flex items-center rounded-md bg-slate-200/70 dark:bg-slate-800 px-2 py-0.5 text-[10px] font-medium text-slate-500 dark:text-slate-400">
                {{ $resolvedHint }}
            </span>
        @endif
    @elseif ($resolvedHint)
        <span class="hidden xl:inline text-[10px] font-medium text-slate-400 dark:text-slate-500">
            ({{ $resolvedHint }})
        </span>
    @endif
</aside>
