@props([
    'tag' => 'h2',
    'title',
    'size' => 'md',
])

@php
    $allowedTags = ['h1', 'h2', 'h3', 'p'];
    $resolvedTag = in_array($tag, $allowedTags, true) ? $tag : 'h2';
    $barHeight = $size === 'sm' ? 'h-4' : 'h-5';
    $textClass = $size === 'sm'
        ? 'text-sm font-bold'
        : 'text-base sm:text-lg font-bold tracking-tight';
@endphp

<{{ $resolvedTag }} {{ $attributes->merge(['class' => "inline-flex items-center gap-2 {$textClass} text-slate-900 dark:text-slate-100"]) }}>
    <span class="inline-block {{ $barHeight }} w-1 rounded-full bg-indigo-600 dark:bg-indigo-400" aria-hidden="true"></span>
    <span>{{ $title }}</span>
</{{ $resolvedTag }}>
