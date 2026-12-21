@props([
    'label',
    'name' => null,
    'id' => null,
    'value' => null,
    'description' => null,
])

@php
    $checkboxId = $id ?? ($name ? $name.'-'.\Illuminate\Support\Str::slug((string) ($value ?? 'check')) : 'checkbox-'.md5((string) ($value ?? $label)));
@endphp

<label
    for="{{ $checkboxId }}"
    {{ $attributes->only(['class', 'wire:key'])->merge(['class' => 'ui-subtle ui-text-main flex items-start gap-2.5 rounded-lg border border-slate-300/80 dark:border-slate-700 bg-slate-200/50 dark:bg-slate-800/70 px-3 py-2.5 text-sm text-slate-900 dark:text-slate-100 cursor-pointer hover:border-indigo-400 dark:hover:border-indigo-500 transition']) }}
>
    <input
        id="{{ $checkboxId }}"
        type="checkbox"
        @if ($name) name="{{ $name }}" @endif
        @if (! is_null($value)) value="{{ $value }}" @endif
        {{ $attributes->except(['class', 'wire:key'])->merge(['class' => 'mt-0.5 h-4 w-4 rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500 cursor-pointer']) }}
    >

    <span class="min-w-0 flex-1">
        <span class="ui-text-main block text-sm font-medium text-slate-900 dark:text-slate-100">{{ $label }}</span>
        @if ($description)
            <span class="block text-xs ui-muted text-slate-500 dark:text-slate-400">{{ $description }}</span>
        @endif
    </span>
</label>
