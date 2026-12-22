@props([
    'column',
    'label',
    'sortBy' => '',
    'sortDir' => '',
    'action' => 'sortByColumn',
    'align' => 'left',
])

@php
    $isActive = $sortBy === $column && in_array($sortDir, ['asc', 'desc'], true);
    $ariaSort = match (true) {
        $isActive && $sortDir === 'asc' => 'ascending',
        $isActive && $sortDir === 'desc' => 'descending',
        default => 'none',
    };
    $iconName = match (true) {
        $isActive && $sortDir === 'asc' => 'sort-asc',
        $isActive && $sortDir === 'desc' => 'sort-desc',
        default => 'sort',
    };
    $nextStateHint = match (true) {
        $isActive && $sortDir === 'asc' => 'urutkan menurun',
        $isActive && $sortDir === 'desc' => 'hapus urutan',
        default => 'urutkan menaik',
    };
    $alignClass = $align === 'right' ? 'text-right' : 'text-left';
    $justifyClass = $align === 'right' ? 'justify-end' : 'justify-start';
@endphp

<th
    scope="col"
    aria-sort="{{ $ariaSort }}"
    {{ $attributes->merge([
        'class' => 'px-4 py-3 '.$alignClass.' text-xs font-semibold uppercase tracking-wider whitespace-nowrap',
    ]) }}
>
    <button
        type="button"
        wire:click="{{ $action }}('{{ $column }}')"
        title="Urutkan berdasarkan {{ $label }} ({{ $nextStateHint }})"
        class="group inline-flex {{ $justifyClass }} items-center gap-1 uppercase tracking-wider cursor-pointer transition {{ $isActive ? 'text-indigo-600 dark:text-indigo-400' : 'ui-muted text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-100' }}"
    >
        <span>{{ $label }}</span>
        <x-admin.icon
            :name="$iconName"
            class="w-3.5 h-3.5 transition {{ $isActive ? 'opacity-100 text-indigo-600 dark:text-indigo-400' : 'opacity-50 group-hover:opacity-100' }}"
        />
    </button>
</th>
