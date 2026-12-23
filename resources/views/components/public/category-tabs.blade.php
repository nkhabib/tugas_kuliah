@props([
    'categories' => collect(),
    'activeCategory' => null,
    'search' => '',
])

<nav
    aria-label="Kategori artikel"
    class="rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb]/90 dark:bg-slate-900/90 px-2.5 py-2 shadow-sm"
>
    <div class="tabs-scroll flex items-center gap-1.5 overflow-x-auto">
        <a
            href="{{ route('home', $search !== '' ? ['q' => $search] : []) }}"
            @if (! $activeCategory) aria-current="page" @endif
            class="shrink-0 inline-flex items-center rounded-lg px-3.5 py-1.5 text-xs sm:text-sm font-medium transition {{ ! $activeCategory
                ? 'bg-indigo-600 dark:bg-indigo-500 text-slate-50 shadow-sm'
                : 'text-slate-700 dark:text-slate-300 hover:bg-slate-200/80 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-slate-100' }}"
        >
            Semua
        </a>

        @foreach ($categories as $category)
            @php
                $isActiveTab = $activeCategory && $activeCategory->id === $category->id;
                $tabParams = array_filter([
                    'kategori' => $category->slug,
                    'q' => $search !== '' ? $search : null,
                ], static fn ($value) => $value !== null);
            @endphp
            <a
                href="{{ route('home', $tabParams) }}"
                @if ($isActiveTab) aria-current="page" @endif
                class="shrink-0 inline-flex items-center rounded-lg px-3.5 py-1.5 text-xs sm:text-sm font-medium whitespace-nowrap transition {{ $isActiveTab
                    ? 'bg-indigo-600 dark:bg-indigo-500 text-slate-50 shadow-sm'
                    : 'text-slate-700 dark:text-slate-300 hover:bg-slate-200/80 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-slate-100' }}"
            >
                {{ $category->name }}
            </a>
        @endforeach
    </div>
</nav>
