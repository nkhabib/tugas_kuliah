@props([
    'type' => 'info',
    'message' => null,
])

@php
    $typeClasses = match ($type) {
        'success' => 'ui-alert-success border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/60 dark:text-emerald-200',
        'error' => 'ui-alert-error border-red-200 bg-red-50 text-red-800 dark:border-red-900/60 dark:bg-red-950/60 dark:text-red-200',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/60 dark:text-amber-200',
        default => 'ui-alert-info border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-900/60 dark:bg-blue-950/60 dark:text-blue-200',
    };
@endphp

<div
    role="alert"
    aria-live="polite"
    {{ $attributes->merge(['class' => 'rounded-lg border px-4 py-3 text-sm '.$typeClasses]) }}
>
    {{ $message ?? $slot }}
</div>
