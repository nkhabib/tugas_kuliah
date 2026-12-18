@props([
    'user',
])

@php
    $initials = collect(explode(' ', (string) ($user?->name ?? 'A')))
        ->filter()
        ->take(2)
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
@endphp

<div class="relative" x-data="{ open: false }" x-on:keydown.escape.window="open = false">
    <button
        type="button"
        x-on:click="open = !open"
        :aria-expanded="open"
        aria-haspopup="menu"
        class="ui-icon-btn inline-flex items-center gap-2.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 px-2.5 py-1.5 text-left hover:bg-slate-200 dark:hover:bg-slate-700 transition cursor-pointer"
    >
        <span class="ui-btn-primary inline-flex h-7 w-7 items-center justify-center rounded-full bg-indigo-600 dark:bg-indigo-500 text-xs font-semibold text-slate-50">
            {{ $initials }}
        </span>
        <span class="hidden sm:flex flex-col leading-tight">
            <span class="text-xs font-semibold text-slate-900 dark:text-slate-100">{{ $user?->name }}</span>
            <span class="text-[11px] ui-muted text-slate-600 dark:text-slate-400">{{ $user?->roleLabel() }}</span>
        </span>
        <x-admin.icon name="chevron-down" class="w-3.5 h-3.5 ui-muted text-slate-500 dark:text-slate-400" />
    </button>

    <div
        x-show="open"
        x-cloak
        x-on:click.outside="open = false"
        role="menu"
        class="ui-surface ui-dropdown absolute right-0 mt-2 w-56 rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-1.5 shadow-lg z-40"
    >
        <div class="px-3 py-2 border-b border-slate-300/80 dark:border-slate-800">
            <p class="text-xs font-semibold text-slate-900 dark:text-slate-100 truncate">{{ $user?->name }}</p>
            <p class="text-xs ui-muted text-slate-600 dark:text-slate-400 truncate">{{ $user?->email }}</p>
        </div>

        <div class="py-1 flex flex-col gap-0.5">
            <a
                href="{{ route('admin.profile') }}"
                wire:navigate
                role="menuitem"
                class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-slate-700 dark:text-slate-200 hover:bg-slate-200/70 dark:hover:bg-slate-800"
            >
                <x-admin.icon name="user" class="w-4 h-4" />
                <span>Profil Saya</span>
            </a>

            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button
                    type="submit"
                    role="menuitem"
                    class="w-full flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40 cursor-pointer text-left"
                >
                    <x-admin.icon name="logout" class="w-4 h-4" />
                    <span>Keluar</span>
                </button>
            </form>
        </div>
    </div>
</div>
