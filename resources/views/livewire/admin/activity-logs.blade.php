<div
    class="flex flex-col gap-6"
    x-data
    x-on:keydown.escape.window="if ($wire.selectedActivityId) { $wire.closeDetail(); }"
>
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-stat-card
            label="Total Log (Filter)"
            :value="number_format($stats['total_count'])"
            hint="Total catatan sesuai filter aktif"
            badge="Audit"
        />

        <x-stat-card
            label="Aktivitas Hari Ini"
            :value="number_format($stats['today_count'])"
            hint="Catatan yang masuk sepanjang hari ini"
        />

        <x-stat-card
            label="User Aktif (Filter)"
            :value="number_format($stats['active_users_count'])"
            hint="Jumlah pelaku unik pada hasil filter"
        />

        <x-stat-card
            label="Aktivitas Auth"
            :value="number_format($stats['auth_count'])"
            hint="Login, logout, dan reset password"
        />
    </div>

    <x-card
        title="Filter Log Aktivitas"
        :subtitle="'Riwayat bersifat read-only. Log lebih dari '.$retentionDays.' hari dibersihkan otomatis oleh scheduler.'"
    >
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
            <x-input
                label="Pencarian"
                name="search"
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Deskripsi, nama, email, IP..."
            />

            <x-select label="User (Pelaku)" name="causerId" wire:model.live="causerId">
                <option value="">Semua User</option>
                <option value="system">Sistem / Anonim</option>
                @foreach ($users as $filterUser)
                    <option value="{{ $filterUser->id }}">
                        {{ $filterUser->name }} ({{ $filterUser->email }})
                    </option>
                @endforeach
            </x-select>

            <x-select label="Kategori" name="logName" wire:model.live="logName">
                <option value="">Semua Kategori</option>
                @foreach ($logNames as $name)
                    <option value="{{ $name }}">{{ $this->logNameLabel($name) }}</option>
                @endforeach
            </x-select>

            <x-select label="Jenis Aktivitas" name="event" wire:model.live="event">
                <option value="">Semua Aktivitas</option>
                @foreach ($events as $eventName)
                    <option value="{{ $eventName }}">{{ $this->eventLabel($eventName) }}</option>
                @endforeach
            </x-select>

            <x-input
                label="Dari Tanggal"
                name="dateFrom"
                type="date"
                wire:model.live="dateFrom"
            />

            <x-input
                label="Sampai Tanggal"
                name="dateTo"
                type="date"
                wire:model.live="dateTo"
            />

            <x-select label="Urutan" name="sort" wire:model.live="sort">
                <option value="latest">Terbaru</option>
                <option value="oldest">Terlama</option>
            </x-select>

            <x-select label="Per Halaman" name="perPage" wire:model.live="perPage">
                <option value="10">10 baris</option>
                <option value="20">20 baris</option>
                <option value="50">50 baris</option>
                <option value="100">100 baris</option>
            </x-select>
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-300/70 dark:border-slate-800 pt-4">
            <p class="text-xs ui-muted text-slate-600 dark:text-slate-400" wire:loading.remove>
                Menampilkan {{ $activities->count() }} dari {{ number_format($activities->total()) }} catatan aktivitas.
            </p>
            <p class="text-xs font-medium text-indigo-600 dark:text-indigo-400" wire:loading>
                Memuat data aktivitas...
            </p>

            @if ($hasActiveFilters)
                <x-button type="button" variant="secondary" wire:click="resetFilters">
                    Reset Filter
                </x-button>
            @endif
        </div>
    </x-card>

    <x-card title="Riwayat Aktivitas User" subtitle="Klik tombol Detail pada baris untuk melihat perubahan data dan metadata lengkap.">
        @if ($activities->isEmpty())
            <div class="rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-slate-200/40 dark:bg-slate-800/40 px-6 py-12 text-center">
                <p class="text-sm font-semibold ui-text-main text-slate-800 dark:text-slate-200">
                    Tidak ada log aktivitas ditemukan
                </p>
                <p class="mt-1 text-xs ui-muted text-slate-600 dark:text-slate-400">
                    @if ($hasActiveFilters)
                        Coba ubah atau reset filter pencarian dan rentang tanggal Anda.
                    @else
                        Aktivitas login, perubahan profil, dan pengelolaan role akan tercatat secara otomatis di sini.
                    @endif
                </p>
            </div>
        @else
            <div class="overflow-x-auto -mx-5 sm:-mx-6">
                <table class="min-w-full divide-y divide-slate-300/80 dark:divide-slate-800 text-sm">
                    <thead class="bg-slate-200/60 dark:bg-slate-800/70">
                        <tr>
                            <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                Waktu
                            </th>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                Pelaku
                            </th>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                Kategori
                            </th>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                Aktivitas
                            </th>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400">
                                Deskripsi
                            </th>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                IP
                            </th>
                            <th scope="col" class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-300/60 dark:divide-slate-800">
                        @foreach ($activities as $activity)
                            @php
                                $eventVariant = $this->eventBadgeVariant($activity->event);
                                $badgeClass = $eventVariant === 'danger'
                                    ? 'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium bg-red-100 dark:bg-red-950/60 text-red-700 dark:text-red-300 border border-red-200 dark:border-red-900'
                                    : null;
                                $ipAddress = $activity->getProperty('ip_address');
                            @endphp
                            <tr
                                wire:key="activity-row-{{ $activity->id }}"
                                class="hover:bg-slate-200/40 dark:hover:bg-slate-800/40 transition"
                            >
                                <td class="px-5 py-3.5 whitespace-nowrap align-top">
                                    <div class="text-xs font-medium ui-text-main text-slate-900 dark:text-slate-100">
                                        {{ $activity->created_at?->format('d M Y, H:i:s') }}
                                    </div>
                                    <div class="text-xs ui-muted text-slate-500 dark:text-slate-400">
                                        {{ $activity->created_at?->diffForHumans() }}
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-top">
                                    @if ($activity->causer instanceof \App\Models\User)
                                        <div class="text-xs font-semibold ui-text-main text-slate-900 dark:text-slate-100">
                                            {{ $activity->causer->name }}
                                        </div>
                                        <div class="text-xs ui-muted text-slate-500 dark:text-slate-400">
                                            {{ $activity->causer->email }}
                                        </div>
                                    @else
                                        <div class="text-xs font-medium ui-muted text-slate-600 dark:text-slate-400">
                                            Sistem / Anonim
                                        </div>
                                        @if ($activity->getProperty('email'))
                                            <div class="text-xs ui-muted text-slate-500 dark:text-slate-400">
                                                {{ $activity->getProperty('email') }}
                                            </div>
                                        @endif
                                    @endif
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-top">
                                    <x-badge variant="neutral">
                                        {{ $this->logNameLabel($activity->log_name) }}
                                    </x-badge>
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-top">
                                    @if ($badgeClass !== null)
                                        <span class="{{ $badgeClass }}">
                                            {{ $this->eventLabel($activity->event) }}
                                        </span>
                                    @else
                                        <x-badge :variant="$eventVariant">
                                            {{ $this->eventLabel($activity->event) }}
                                        </x-badge>
                                    @endif
                                </td>

                                <td class="px-4 py-3.5 align-top min-w-[220px]">
                                    <div class="text-xs font-medium ui-text-main text-slate-900 dark:text-slate-100">
                                        {{ $activity->description }}
                                    </div>
                                    @if ($activity->subject_type !== null)
                                        <div class="mt-0.5 text-xs ui-muted text-slate-500 dark:text-slate-400">
                                            Subjek: {{ $this->subjectLabel($activity) }}
                                        </div>
                                    @endif
                                </td>

                                <td class="px-4 py-3.5 whitespace-nowrap align-top font-mono text-xs ui-muted text-slate-600 dark:text-slate-400">
                                    {{ is_string($ipAddress) && $ipAddress !== '' ? $ipAddress : '—' }}
                                </td>

                                <td class="px-5 py-3.5 whitespace-nowrap text-right align-top">
                                    <x-button
                                        type="button"
                                        variant="secondary"
                                        class="px-3 py-1.5 text-xs"
                                        wire:click="showDetail({{ $activity->id }})"
                                    >
                                        Detail
                                    </x-button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($activities->hasPages())
                <div class="mt-5 border-t border-slate-300/70 dark:border-slate-800 pt-4">
                    {{ $activities->links() }}
                </div>
            @endif
        @endif
    </x-card>

    @if ($selectedActivity !== null)
        @php
            $changes = $selectedActivity->attribute_changes?->toArray() ?? [];
            $oldChanges = is_array($changes['old'] ?? null) ? $changes['old'] : [];
            $newChanges = is_array($changes['attributes'] ?? null) ? $changes['attributes'] : [];
            $diffKeys = array_values(array_unique(array_merge(array_keys($oldChanges), array_keys($newChanges))));

            $properties = $selectedActivity->properties?->toArray() ?? [];
            $ipAddress = $properties['ip_address'] ?? null;
            $userAgent = $properties['user_agent'] ?? null;
            $extraProperties = \Illuminate\Support\Arr::except($properties, ['ip_address', 'user_agent']);
        @endphp

        <div
            class="ui-modal-backdrop fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 dark:bg-black/80 backdrop-blur-sm p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="activity-detail-title"
            wire:click.self="closeDetail"
        >
            <div class="ui-modal-panel w-full max-w-2xl max-h-[90vh] flex flex-col rounded-xl border border-slate-300 dark:border-slate-600/80 bg-[#f8fafc] dark:bg-slate-800 ring-1 ring-slate-900/10 dark:ring-white/10 shadow-2xl shadow-slate-900/30 dark:shadow-black/60 overflow-hidden">
                <div class="flex items-start justify-between gap-4 border-b border-slate-300/90 dark:border-slate-700 bg-slate-100/80 dark:bg-slate-900/50 px-6 py-4">
                    <div>
                        <h2 id="activity-detail-title" class="text-base font-semibold ui-text-main text-slate-900 dark:text-slate-100">
                            Detail Log Aktivitas #{{ $selectedActivity->id }}
                        </h2>
                        <p class="mt-0.5 text-xs ui-muted text-slate-600 dark:text-slate-400">
                            {{ $selectedActivity->created_at?->format('d M Y, H:i:s') }} &bull; {{ $selectedActivity->created_at?->diffForHumans() }}
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="closeDetail"
                        class="rounded-lg p-1.5 text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100 hover:bg-slate-200 dark:hover:bg-slate-700 transition cursor-pointer"
                        aria-label="Tutup detail aktivitas"
                    >
                        <x-admin.icon name="close" class="w-5 h-5" />
                    </button>
                </div>

                <div class="overflow-y-auto px-6 py-5 flex flex-col gap-5">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                        <div class="rounded-lg border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-900/80 p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-400">
                                Pelaku
                            </p>
                            @if ($selectedActivity->causer instanceof \App\Models\User)
                                <p class="mt-1 font-semibold ui-text-main text-slate-900 dark:text-slate-100">
                                    {{ $selectedActivity->causer->name }}
                                </p>
                                <p class="text-xs ui-muted text-slate-600 dark:text-slate-400">
                                    {{ $selectedActivity->causer->email }}
                                </p>
                            @else
                                <p class="mt-1 font-medium ui-muted text-slate-700 dark:text-slate-300">
                                    Sistem / Anonim
                                </p>
                            @endif
                        </div>

                        <div class="rounded-lg border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-900/80 p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-400">
                                Kategori & Aktivitas
                            </p>
                            <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                <x-badge variant="neutral">{{ $this->logNameLabel($selectedActivity->log_name) }}</x-badge>
                                <x-badge variant="accent">{{ $this->eventLabel($selectedActivity->event) }}</x-badge>
                            </div>
                        </div>

                        <div class="sm:col-span-2 rounded-lg border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-900/80 p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-400">
                                Deskripsi
                            </p>
                            <p class="mt-1 ui-text-main text-slate-900 dark:text-slate-100">
                                {{ $selectedActivity->description }}
                            </p>
                            @if ($selectedActivity->subject_type !== null)
                                <p class="mt-1 text-xs ui-muted text-slate-600 dark:text-slate-400">
                                    Subjek: {{ $this->subjectLabel($selectedActivity) }}
                                </p>
                            @endif
                        </div>

                        <div class="rounded-lg border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-900/80 p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-400">
                                Alamat IP
                            </p>
                            <p class="mt-1 font-mono text-xs ui-text-main text-slate-900 dark:text-slate-100">
                                {{ is_string($ipAddress) && $ipAddress !== '' ? $ipAddress : '—' }}
                            </p>
                        </div>

                        <div class="rounded-lg border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-900/80 p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-400">
                                User Agent
                            </p>
                            <p class="mt-1 break-words text-xs ui-text-main text-slate-900 dark:text-slate-100">
                                {{ is_string($userAgent) && $userAgent !== '' ? $userAgent : '—' }}
                            </p>
                        </div>
                    </div>

                    @if ($diffKeys !== [])
                        <div>
                            <h3 class="text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 mb-2">
                                Perubahan Data
                            </h3>
                            <div class="overflow-x-auto rounded-lg border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5]/60 dark:bg-slate-900/60">
                                <table class="w-full min-w-[460px] table-fixed divide-y divide-slate-300/80 dark:divide-slate-700 text-xs">
                                    <thead class="bg-slate-200/80 dark:bg-slate-900/90">
                                        <tr>
                                            <th class="w-1/4 px-4 py-2.5 text-left font-semibold ui-muted text-slate-600 dark:text-slate-400">
                                                Atribut
                                            </th>
                                            <th class="w-[37.5%] px-4 py-2.5 text-left font-semibold ui-muted text-slate-600 dark:text-slate-400">
                                                Sebelum
                                            </th>
                                            <th class="w-[37.5%] px-4 py-2.5 text-left font-semibold ui-muted text-slate-600 dark:text-slate-400">
                                                Sesudah
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-300/60 dark:divide-slate-700/80">
                                        @foreach ($diffKeys as $key)
                                            @php
                                                $hasOld = array_key_exists($key, $oldChanges);
                                                $oldVal = $hasOld ? $oldChanges[$key] : null;
                                                $hasNew = array_key_exists($key, $newChanges);
                                                $newVal = $hasNew ? $newChanges[$key] : null;
                                            @endphp
                                            <tr>
                                                <td class="px-4 py-3 font-mono font-medium ui-text-main text-slate-900 dark:text-slate-100 align-top break-words">
                                                    {{ $key }}
                                                </td>
                                                <td class="px-4 py-3 align-top break-words">
                                                    @if (! $hasOld)
                                                        <span class="text-slate-400 dark:text-slate-500">—</span>
                                                    @elseif (is_array($oldVal) && $oldVal === [])
                                                        <span class="italic text-slate-500 dark:text-slate-400">Tidak ada</span>
                                                    @elseif (is_array($oldVal) && array_is_list($oldVal))
                                                        <div class="flex flex-wrap gap-1.5">
                                                            @foreach ($oldVal as $item)
                                                                <span class="inline-flex items-center rounded-md border border-red-300/70 dark:border-red-500/30 bg-red-100/80 dark:bg-red-500/10 px-2 py-0.5 font-mono text-[11px] text-red-700 dark:text-red-300">{{ $this->formatValue($item) }}</span>
                                                            @endforeach
                                                        </div>
                                                    @elseif (is_array($oldVal))
                                                        <pre class="m-0 overflow-x-auto whitespace-pre-wrap break-words rounded border border-red-300/60 dark:border-red-500/25 bg-red-50/70 dark:bg-red-950/30 p-2 font-mono text-[11px] text-red-700 dark:text-red-300">{{ json_encode($oldVal, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                                    @else
                                                        <span class="text-red-700 dark:text-red-300">{{ $this->formatValue($oldVal) }}</span>
                                                    @endif
                                                </td>
                                                <td class="px-4 py-3 align-top break-words">
                                                    @if (! $hasNew)
                                                        <span class="text-slate-400 dark:text-slate-500">—</span>
                                                    @elseif (is_array($newVal) && $newVal === [])
                                                        <span class="italic text-slate-500 dark:text-slate-400">Tidak ada</span>
                                                    @elseif (is_array($newVal) && array_is_list($newVal))
                                                        <div class="flex flex-wrap gap-1.5">
                                                            @foreach ($newVal as $item)
                                                                <span class="inline-flex items-center rounded-md border border-emerald-300/70 dark:border-emerald-500/30 bg-emerald-100/80 dark:bg-emerald-500/10 px-2 py-0.5 font-mono text-[11px] text-emerald-700 dark:text-emerald-300">{{ $this->formatValue($item) }}</span>
                                                            @endforeach
                                                        </div>
                                                    @elseif (is_array($newVal))
                                                        <pre class="m-0 overflow-x-auto whitespace-pre-wrap break-words rounded border border-emerald-300/60 dark:border-emerald-500/25 bg-emerald-50/70 dark:bg-emerald-950/30 p-2 font-mono text-[11px] text-emerald-700 dark:text-emerald-300">{{ json_encode($newVal, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                                    @else
                                                        <span class="text-emerald-700 dark:text-emerald-300">{{ $this->formatValue($newVal) }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    @if ($extraProperties !== [])
                        <div>
                            <h3 class="text-xs font-semibold uppercase tracking-wider ui-muted text-slate-600 dark:text-slate-400 mb-2">
                                Metadata Tambahan
                            </h3>
                            <pre class="m-0 overflow-x-auto rounded-lg border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-900/80 p-3.5 text-xs font-mono ui-text-main text-slate-800 dark:text-slate-200">{{ json_encode($extraProperties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                        </div>
                    @endif
                </div>

                <div class="flex justify-end border-t border-slate-300/90 dark:border-slate-700 bg-slate-100/80 dark:bg-slate-900/50 px-6 py-3.5">
                    <x-button type="button" variant="secondary" wire:click="closeDetail">
                        Tutup
                    </x-button>
                </div>
            </div>
        </div>
    @endif
</div>
