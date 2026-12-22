@props([
    'label' => null,
    'name',
    'id' => null,
    'rows' => 3,
    'hint' => null,
    'required' => false,
])

@php
    $textareaId = $id ?? $name;
@endphp

<div>
    @if ($label)
        <label for="{{ $textareaId }}" class="block mb-1.5 text-sm font-medium text-slate-700 dark:text-zinc-200">
            {{ $label }}
            @if ($required)
                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <textarea
        id="{{ $textareaId }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @if ($required) required @endif
        {{ $attributes->merge([
            'class' => 'ui-input w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-950 px-3.5 py-2 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500',
        ]) }}
    >{{ $slot }}</textarea>

    @if ($hint)
        <p class="mt-1.5 text-xs ui-muted text-slate-500 dark:text-zinc-400">{{ $hint }}</p>
    @endif

    @error($name)
        <p class="ui-error-text mt-1.5 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
    @enderror
</div>
