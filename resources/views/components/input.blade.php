@props([
    'label' => null,
    'name',
    'id' => null,
    'type' => 'text',
    'hint' => null,
    'required' => false,
])

@php
    $inputId = $id ?? $name;
@endphp

<div>
    @if ($label)
        <label for="{{ $inputId }}" class="block mb-1.5 text-sm font-medium text-slate-700 dark:text-zinc-200">
            {{ $label }}
            @if ($required)
                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <input
        id="{{ $inputId }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @if ($required) required @endif
        {{ $attributes->merge([
            'class' => 'ui-input w-full rounded-lg border border-slate-300 dark:border-zinc-700 bg-white dark:bg-zinc-950 px-3.5 py-2 text-sm text-slate-900 dark:text-zinc-100 placeholder:text-slate-400 dark:placeholder:text-zinc-500 focus:outline-none focus:ring-2 focus:ring-slate-900 dark:focus:ring-zinc-100',
        ]) }}
    >

    @if ($hint)
        <p class="mt-1.5 text-xs ui-muted text-slate-500 dark:text-zinc-400">{{ $hint }}</p>
    @endif

    @error($name)
        <p class="ui-error-text mt-1.5 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
    @enderror
</div>
