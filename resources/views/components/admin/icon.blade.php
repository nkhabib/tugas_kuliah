@props([
    'name',
])

@php
    $paths = match ($name) {
        'home' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5Z" />',
        'document' => '<path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Zm7 1v4h4M9 13h6M9 17h4" />',
        'tag' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 7.5A2.5 2.5 0 0 1 5.5 5h4.38a2 2 0 0 1 1.41.59l7.12 7.12a2 2 0 0 1 0 2.83l-3.88 3.88a2 2 0 0 1-2.83 0L4.59 12.29A2 2 0 0 1 4 10.88V7.5Z" /><circle cx="8" cy="8.5" r="1" />',
        'check' => '<path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4m6 2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />',
        'ban' => '<circle cx="12" cy="12" r="9" /><path stroke-linecap="round" stroke-linejoin="round" d="m5.636 5.636 12.728 12.728" />',
        'users' => '<path stroke-linecap="round" stroke-linejoin="round" d="M16 19v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1m18 0v-1a4 4 0 0 0-3-3.87M15 3.13a4 4 0 0 1 0 7.75M12 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" />',
        'shield' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4 6v6c0 5 3.5 8.5 8 9 4.5-.5 8-4 8-9V6l-8-3Zm-2.5 9.5 1.8 1.8 3.7-3.8" />',
        'activity' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 1 1-10-10 9.96 9.96 0 0 1 7.07 2.93M22 4v5h-5" />',
        'user' => '<path stroke-linecap="round" stroke-linejoin="round" d="M19 21v-1a5 5 0 0 0-5-5h-4a5 5 0 0 0-5 5v1m7-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" />',
        'sun' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m0 14v2m9-9h-2M5 12H3m15.36 6.36-1.41-1.41M7.05 7.05 5.64 5.64m12.72 0-1.41 1.41M7.05 16.95l-1.41 1.41M16 12a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" />',
        'moon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z" />',
        'menu' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />',
        'close' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6 6 18" />',
        'logout' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3" />',
        'chevron-down' => '<path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />',
        'plus' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />',
        'pencil' => '<path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 2.651 2.651L8.25 18.401 4.5 19.5l1.099-3.75L16.862 4.487Z" />',
        'trash' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16m-10 4v6m4-6v6M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3m-9 0 1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13" />',
        'lock' => '<path stroke-linecap="round" stroke-linejoin="round" d="M16 10V7a4 4 0 0 0-8 0v3m-2 0h12a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1Z" />',
        'sort' => '<path stroke-linecap="round" stroke-linejoin="round" d="m8 9 4-4 4 4m0 6-4 4-4-4" />',
        'sort-asc' => '<path stroke-linecap="round" stroke-linejoin="round" d="m8 14 4-4 4 4" />',
        'sort-desc' => '<path stroke-linecap="round" stroke-linejoin="round" d="m8 10 4 4 4-4" />',
        'settings' => '<path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 0 0 1.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 0 0-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 0 0-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 0 0-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 0 0-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 0 0 1.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065Z" /><circle cx="12" cy="12" r="3" />',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2" /><circle cx="9" cy="9" r="1.5" /><path stroke-linecap="round" stroke-linejoin="round" d="m21 15-5-5-8 8" />',
        'map-pin' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 21s7-5.5 7-11a7 7 0 1 0-14 0c0 5.5 7 11 7 11Z" /><circle cx="12" cy="10" r="2.5" />',
        'globe' => '<circle cx="12" cy="12" r="9" /><path stroke-linecap="round" stroke-linejoin="round" d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" />',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2" /><path stroke-linecap="round" stroke-linejoin="round" d="m3 7 9 6 9-6" />',
        'phone' => '<path stroke-linecap="round" stroke-linejoin="round" d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z" />',
        'file-plus' => '<path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Zm7 1v4h4M12 11v6m-3-3h6" />',
        'eye' => '<path stroke-linecap="round" stroke-linejoin="round" d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" />',
        'upload' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0-4 4m4-4 4 4M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3" />',
        'search' => '<circle cx="11" cy="11" r="7" /><path stroke-linecap="round" stroke-linejoin="round" d="m20 20-3.5-3.5" />',
        'clock' => '<circle cx="12" cy="12" r="9" /><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2" />',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2" /><path stroke-linecap="round" stroke-linejoin="round" d="M16 3v4M8 3v4M3 10h18" />',
        'megaphone' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 11v2a1 1 0 0 0 1 1h2l3.5 5H11l-1.5-5H13l7 3V7l-7 3H4a1 1 0 0 0-1 1Z" />',
        'user-plus' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 21v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1m6.5-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM19 8v6m-3-3h6" />',
        'bookmark' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6 4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18l-6-3.5L6 22V4Z" />',
        'bookmark-filled' => '<path fill="currentColor" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" d="M6 4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18l-6-3.5L6 22V4Z" />',
        'book-open' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6.5A3.5 3.5 0 0 0 8.5 3H3v15h6a3 3 0 0 1 3 3m0-14.5A3.5 3.5 0 0 1 15.5 3H21v15h-6a3 3 0 0 0-3 3m0-14.5V21" />',
        'sparkles' => '<path stroke-linecap="round" stroke-linejoin="round" d="m12 3 1.7 4.8L18.5 9.5l-4.8 1.7L12 16l-1.7-4.8L5.5 9.5l4.8-1.7L12 3Zm6.5 11 .85 2.15L21.5 17l-2.15.85L18.5 20l-.85-2.15L15.5 17l2.15-.85L18.5 14ZM5 15l.65 1.35L7 17l-1.35.65L5 19l-.65-1.35L3 17l1.35-.65L5 15Z" />',
        'flame' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3c1 3.5 4.5 5.2 4.5 9.5a4.5 4.5 0 1 1-9 0c0-1.9.9-3.6 2-4.8.1 1.4.8 2.3 1.5 2.8-.2-2.7.1-5.2 1-7.5Z" />',
        'folder' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z" />',
        'arrow-right' => '<path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6" />',
        'chart-bar' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 20h16M7 20v-7m5 7V5m5 15v-10" />',
        'link' => '<path stroke-linecap="round" stroke-linejoin="round" d="M10 13a5 5 0 0 0 7.07 0l2.12-2.12a5 5 0 0 0-7.07-7.07L10.9 5m3.1 6a5 5 0 0 0-7.07 0L4.8 13.12a5 5 0 0 0 7.07 7.07L13.1 19" />',
        default => '<circle cx="12" cy="12" r="3" />',
    };
@endphp

<svg
    {{ $attributes->merge(['class' => 'w-4 h-4 shrink-0']) }}
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.75"
    aria-hidden="true"
>
    {!! $paths !!}
</svg>
