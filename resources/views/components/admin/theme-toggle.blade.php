<div
    x-data="{
        dark: document.documentElement.classList.contains('dark'),
        sync() {
            this.dark = document.documentElement.classList.contains('dark');
        },
        toggle() {
            this.dark = !this.dark;
            localStorage.setItem('theme', this.dark ? 'dark' : 'light');
            document.documentElement.classList.toggle('dark', this.dark);
            document.documentElement.dataset.theme = this.dark ? 'dark' : 'light';
        }
    }"
    x-on:livewire:navigated.window="sync()"
>
    <button
        type="button"
        x-on:click="toggle()"
        :aria-label="dark ? 'Ubah ke mode terang' : 'Ubah ke mode gelap'"
        :title="dark ? 'Mode Terang' : 'Mode Gelap'"
        {{ $attributes->merge([
            'class' => 'ui-icon-btn inline-flex items-center gap-2 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-700 transition cursor-pointer',
        ]) }}
    >
        <span x-show="!dark" class="inline-flex items-center gap-1.5">
            <x-admin.icon name="moon" class="w-4 h-4" />
            <span class="hidden sm:inline">Dark</span>
        </span>
        <span x-show="dark" x-cloak class="inline-flex items-center gap-1.5">
            <x-admin.icon name="sun" class="w-4 h-4" />
            <span class="hidden sm:inline">Light</span>
        </span>
    </button>
</div>
