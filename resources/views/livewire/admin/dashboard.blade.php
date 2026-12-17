<div class="flex flex-col gap-4">
    <section class="ui-surface rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-6 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="mb-2">
                    <x-badge variant="success">{{ $user?->roleLabel() }}</x-badge>
                </div>
                <h1 class="text-xl font-semibold text-slate-900 dark:text-zinc-100">
                    Panel Admin Berita &amp; Artikel
                </h1>
                <p class="mt-1 text-sm ui-muted text-slate-600 dark:text-zinc-400">
                    Masuk sebagai <strong>{{ $user?->name }}</strong> ({{ $user?->email }})
                </p>
            </div>

            <x-button
                type="button"
                variant="secondary"
                wire:click="logout"
                loading-target="logout"
            >
                Keluar
            </x-button>
        </div>
    </section>
</div>
