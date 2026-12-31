@props([
    'ad' => null,
    'variant' => null,
])

@if ($ad instanceof \App\Models\Advertisement)
    @php
        $resolvedVariant = $variant ?? ($ad->placement?->variant() ?? 'banner');
        $bannerUrl = $ad->bannerUrl();
        $clickUrl = $ad->clickUrl();
        $isTopbar = $resolvedVariant === 'topbar';
        $isEager = in_array($resolvedVariant, ['topbar', 'banner'], true);
        $label = $ad->title;
        $badgeText = $ad->resolvedBadgeLabel();
        $altText = $ad->resolvedAltText();
        $description = trim((string) ($ad->description ?? ''));
        $ctaText = trim((string) ($ad->cta_text ?? ''));
        $sizeHint = $ad->resolvedSizeHint();
        $relAttr = $ad->linkRelAttribute();
        $targetAttr = $ad->open_in_new_tab ? '_blank' : '_self';

        $placeholderClasses = match ($resolvedVariant) {
            'topbar' => 'min-h-[44px] px-3 py-1.5 flex-row items-center justify-center gap-2',
            'banner' => 'min-h-[96px] sm:min-h-[120px] px-5 py-6 flex-col items-center justify-center gap-1.5',
            'sidebar-vertical' => 'min-h-[240px] lg:min-h-[520px] px-4 py-6 flex-col items-center justify-center gap-2',
            'sidebar-box' => 'min-h-[220px] px-4 py-6 flex-col items-center justify-center gap-2',
            default => 'min-h-[96px] px-4 py-5 flex-col items-center justify-center gap-1.5',
        };

        $imageMaxHeightClass = match ($resolvedVariant) {
            'topbar' => 'max-h-[54px] w-auto max-w-full',
            'banner' => 'max-h-[180px] sm:max-h-[220px] w-full',
            'sidebar-vertical' => 'max-h-[600px] w-full',
            'sidebar-box' => 'max-h-[320px] w-full',
            default => 'max-h-[220px] w-full',
        };

        $animationDelay = match ($resolvedVariant) {
            'banner' => '0s',
            'sidebar-vertical' => '0.9s',
            'topbar' => '1.8s',
            'sidebar-box' => '2.7s',
            default => '0.4s',
        };
    @endphp

    @if ($bannerUrl)
        <aside
            role="complementary"
            aria-label="{{ $label }}"
            data-nosnippet
            style="--ad-delay: {{ $animationDelay }};"
            {{ $attributes->merge([
                'class' => 'pub-ad-banner relative flex flex-col overflow-hidden rounded-xl border border-slate-300/80 dark:border-slate-700/80 bg-[#f5f7fb] dark:bg-slate-900 shadow-sm hover:border-indigo-400/80 dark:hover:border-indigo-400/70',
            ]) }}
        >
            @if ($ad->show_label && ! $isTopbar)
                <span class="pointer-events-none absolute top-2 left-2 z-10 inline-flex items-center gap-1.5 rounded-md bg-slate-950/75 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-slate-100 backdrop-blur-sm">
                    <span class="pub-ad-badge-dot" aria-hidden="true"></span>
                    <span>{{ $badgeText }}</span>
                </span>
            @endif

            @if ($clickUrl)
                <a
                    href="{{ $clickUrl }}"
                    target="{{ $targetAttr }}"
                    rel="{{ $relAttr }}"
                    aria-label="{{ $label }}{{ $ad->sponsor_name ? ' - '.$ad->sponsor_name : '' }}"
                    class="pub-ad-img-wrap group flex flex-1 items-center justify-center {{ $isTopbar ? 'px-2 py-1 min-h-[44px]' : 'w-full' }} focus:outline-none focus:ring-2 focus:ring-inset focus:ring-indigo-500"
                >
                    <img
                        src="{{ $bannerUrl }}"
                        alt="{{ $altText }}"
                        loading="{{ $isEager ? 'eager' : 'lazy' }}"
                        decoding="async"
                        class="pub-ad-img {{ $imageMaxHeightClass }} object-contain"
                    >
                </a>
            @else
                <div class="pub-ad-img-wrap flex flex-1 items-center justify-center {{ $isTopbar ? 'px-2 py-1 min-h-[44px]' : 'w-full' }}">
                    <img
                        src="{{ $bannerUrl }}"
                        alt="{{ $altText }}"
                        loading="{{ $isEager ? 'eager' : 'lazy' }}"
                        decoding="async"
                        class="pub-ad-img {{ $imageMaxHeightClass }} object-contain"
                    >
                </div>
            @endif

            @if (! $isTopbar && ($description !== '' || ($ctaText !== '' && $clickUrl)))
                <div class="shrink-0 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200/80 dark:border-slate-800 px-3 py-2 text-xs">
                    @if ($description !== '')
                        <p class="text-slate-600 dark:text-slate-400 leading-snug line-clamp-2 min-w-0 flex-1">
                            {{ $description }}
                        </p>
                    @endif

                    @if ($ctaText !== '' && $clickUrl)
                        <a
                            href="{{ $clickUrl }}"
                            target="{{ $targetAttr }}"
                            rel="{{ $relAttr }}"
                            class="pub-ad-cta shrink-0 inline-flex items-center gap-1 rounded-lg bg-indigo-600 dark:bg-indigo-500 px-2.5 py-1 text-[11px] font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition"
                        >
                            <span>{{ $ctaText }}</span>
                            <span class="pub-ad-cta-arrow" aria-hidden="true">&rarr;</span>
                        </a>
                    @endif
                </div>
            @elseif ($isTopbar && $ad->show_label)
                <span class="pointer-events-none sr-only">{{ $badgeText }}</span>
            @endif
        </aside>
    @else
        <aside
            role="complementary"
            aria-label="{{ $label }}"
            data-nosnippet
            {{ $attributes->merge([
                'class' => "pub-ad flex rounded-xl border border-dashed border-slate-300 dark:border-slate-700 bg-[#f5f7fb]/85 dark:bg-slate-900/70 text-center text-slate-500 dark:text-slate-400 transition {$placeholderClasses}",
            ]) }}
        >
            <div class="inline-flex items-center gap-1.5">
                <x-admin.icon name="megaphone" class="w-3.5 h-3.5 text-slate-400 dark:text-slate-500" />
                <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    {{ $label }}
                </span>
            </div>

            @if (! $isTopbar)
                @if ($description !== '')
                    <p class="text-xs text-slate-500 dark:text-slate-400 max-w-[220px] leading-relaxed">
                        {{ $description }}
                    </p>
                @endif

                @if ($sizeHint)
                    <span class="inline-flex items-center rounded-md bg-slate-200/70 dark:bg-slate-800 px-2 py-0.5 text-[10px] font-medium text-slate-500 dark:text-slate-400">
                        {{ $sizeHint }}
                    </span>
                @endif

                @if ($ctaText !== '' && $clickUrl)
                    <a
                        href="{{ $clickUrl }}"
                        target="{{ $targetAttr }}"
                        rel="{{ $relAttr }}"
                        class="pub-ad-cta mt-1 inline-flex items-center gap-1 rounded-lg bg-indigo-600 dark:bg-indigo-500 px-3 py-1 text-[11px] font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition"
                    >
                        <span>{{ $ctaText }}</span>
                        <span class="pub-ad-cta-arrow" aria-hidden="true">&rarr;</span>
                    </a>
                @endif
            @elseif ($sizeHint)
                <span class="hidden xl:inline text-[10px] font-medium text-slate-400 dark:text-slate-500">
                    ({{ $sizeHint }})
                </span>
            @endif
        </aside>
    @endif
@endif
