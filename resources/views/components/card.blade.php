@props([
    'title' => null,
    'subtitle' => null,
])

<section {{ $attributes->merge(['class' => 'ui-surface rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 shadow-sm']) }}>
    @if ($title || $subtitle || isset($actions))
        <header class="flex flex-wrap items-start justify-between gap-3 px-6 py-4 border-b border-slate-300/80 dark:border-slate-800">
            <div>
                @if ($title)
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $title }}</h2>
                @endif
                @if ($subtitle)
                    <p class="mt-0.5 text-sm ui-muted text-slate-600 dark:text-slate-400">{{ $subtitle }}</p>
                @endif
            </div>

            @isset($actions)
                <div class="flex items-center gap-2">
                    {{ $actions }}
                </div>
            @endisset
        </header>
    @endif

    <div class="p-6">
        {{ $slot }}
    </div>

    @isset($footer)
        <footer class="px-6 py-3.5 border-t border-slate-300/80 dark:border-slate-800 text-xs ui-muted text-slate-600 dark:text-slate-400">
            {{ $footer }}
        </footer>
    @endisset
</section>
