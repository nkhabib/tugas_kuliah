@props([
    'title',
    'subtitle' => null,
    'badge' => null,
])

<section {{ $attributes->merge(['class' => 'ui-surface w-full rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-6 sm:p-8 shadow-sm']) }}>
    <header class="mb-6">
        @if ($badge)
            <div class="mb-3">
                <x-badge variant="accent">{{ $badge }}</x-badge>
            </div>
        @endif

        <h1 class="text-xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
            {{ $title }}
        </h1>

        @if ($subtitle)
            <p class="mt-1.5 text-sm ui-muted text-slate-600 dark:text-slate-400">
                {{ $subtitle }}
            </p>
        @endif
    </header>

    <div>
        {{ $slot }}
    </div>

    @isset($footer)
        <footer class="mt-6 pt-4 border-t border-slate-300/80 dark:border-slate-800 text-xs ui-muted text-slate-600 dark:text-slate-400">
            {{ $footer }}
        </footer>
    @endisset
</section>
