@props([
    'title' => 'Dashboard',
    'user',
])

<header class="ui-surface sticky top-0 z-20 flex h-16 items-center justify-between gap-4 border-b border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb]/95 dark:bg-slate-900/95 px-4 sm:px-6">
    <div class="flex items-center gap-3">
        <button
            type="button"
            x-on:click="sidebarOpen = true"
            aria-label="Buka navigasi"
            class="lg:hidden ui-icon-btn rounded-lg border border-slate-300 dark:border-slate-700 p-2 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-800 cursor-pointer"
        >
            <x-admin.icon name="menu" class="w-4 h-4" />
        </button>

        <h1 class="text-base sm:text-lg font-semibold text-slate-900 dark:text-slate-100">
            {{ $title }}
        </h1>
    </div>

    <div class="flex items-center gap-2.5">
        <x-admin.theme-toggle />
        <x-admin.profile-menu :user="$user" />
    </div>
</header>
