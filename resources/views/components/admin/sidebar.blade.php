@props([
    'user',
    'sections' => [],
    'mobile' => false,
])

@php
    $brandName = $siteSettings->site_name ?? 'Portal Editorial';
    $brandLogoUrl = $siteSettings->logoUrl();
    $brandLogoDarkUrl = $siteSettings->logoDarkUrl() ?: $brandLogoUrl;
    $brandInitials = $siteSettings->initials();
@endphp

<aside {{ $attributes->merge(['class' => 'ui-surface flex h-full w-64 flex-col border-r border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900']) }}>
    <div class="flex h-16 items-center justify-between px-5 border-b border-slate-300/80 dark:border-slate-800">
        <a href="{{ route('admin.dashboard') }}" wire:navigate class="flex items-center gap-2.5 min-w-0">
            @if ($brandLogoUrl)
                <img src="{{ $brandLogoUrl }}" alt="{{ $brandName }}" class="h-8 w-8 rounded-lg object-contain shrink-0 dark:hidden">
                <img src="{{ $brandLogoDarkUrl }}" alt="{{ $brandName }}" class="h-8 w-8 rounded-lg object-contain shrink-0 hidden dark:block">
            @else
                <span class="ui-btn-primary inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-600 dark:bg-indigo-500 text-xs font-bold text-slate-50">
                    {{ $brandInitials }}
                </span>
            @endif
            <span class="flex flex-col leading-tight min-w-0">
                <span class="text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">{{ $brandName }}</span>
                <span class="text-[11px] ui-muted text-slate-500 dark:text-slate-400">Admin Panel</span>
            </span>
        </a>

        @if ($mobile)
            <button
                type="button"
                x-on:click="sidebarOpen = false"
                aria-label="Tutup menu"
                class="ui-icon-btn rounded-lg p-1.5 text-slate-500 hover:bg-slate-200 dark:text-slate-400 dark:hover:bg-slate-800 cursor-pointer"
            >
                <x-admin.icon name="close" class="w-5 h-5" />
            </button>
        @endif
    </div>

    <nav aria-label="Navigasi Admin" class="flex-1 overflow-y-auto px-3 py-4 flex flex-col gap-5">
        @foreach ($sections as $section)
            <div>
                <p class="px-3 mb-2 text-[11px] font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-500">
                    {{ $section['heading'] }}
                </p>
                <div class="flex flex-col gap-1">
                    @foreach ($section['items'] as $item)
                        <x-admin.nav-item
                            :label="$item['label']"
                            :route="$item['route']"
                            :active="$item['active']"
                            :icon="$item['icon']"
                            :badge="$item['badge']"
                        />
                    @endforeach
                </div>
            </div>
        @endforeach
    </nav>

    <div class="p-4 border-t border-slate-300/80 dark:border-slate-800">
        <div class="flex items-center justify-between gap-2">
            <div class="min-w-0">
                <p class="text-xs font-semibold text-slate-900 dark:text-slate-100 truncate">{{ $user?->name }}</p>
                <p class="text-[11px] ui-muted text-slate-600 dark:text-slate-400 truncate">{{ $user?->roleLabel() }}</p>
            </div>
            <x-badge variant="accent">{{ $user?->roleLabel() }}</x-badge>
        </div>
    </div>
</aside>
