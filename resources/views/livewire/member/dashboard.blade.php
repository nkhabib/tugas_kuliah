<div class="space-y-6">
    @if (session('status'))
        <x-alert type="success">{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert type="error">{{ session('error') }}</x-alert>
    @endif

    {{-- Welcome Hero Banner --}}
    <section class="relative overflow-hidden rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-5 sm:p-6 shadow-sm">
        <div
            class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-indigo-500/10 dark:bg-indigo-500/15 blur-3xl"
            aria-hidden="true"
        ></div>

        <div class="relative flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
            <div class="flex items-start sm:items-center gap-4 min-w-0">
                @if ($member->avatar_url)
                    <img
                        src="{{ $member->avatar_url }}"
                        alt="{{ $member->name }}"
                        class="h-14 w-14 sm:h-16 sm:w-16 rounded-2xl object-cover border border-slate-300 dark:border-slate-700 shrink-0 shadow-sm"
                        referrerpolicy="no-referrer"
                    >
                @else
                    <span class="inline-flex h-14 w-14 sm:h-16 sm:w-16 shrink-0 items-center justify-center rounded-2xl bg-indigo-600 dark:bg-indigo-500 text-lg font-bold text-slate-50 shadow-sm">
                        {{ strtoupper(substr($member->name, 0, 2)) }}
                    </span>
                @endif

                <div class="min-w-0 space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($member->email !== null && $member->hasVerifiedEmail())
                            <x-badge variant="success">
                                <x-admin.icon name="check" class="w-3.5 h-3.5" />
                                <span>Email Terverifikasi</span>
                            </x-badge>
                        @else
                            <x-badge variant="accent">
                                <x-admin.icon name="user" class="w-3.5 h-3.5" />
                                <span>Akun Sosial Aktif</span>
                            </x-badge>
                        @endif

                        <x-badge variant="warning">
                            <x-admin.icon name="sparkles" class="w-3.5 h-3.5" />
                            <span>Pratinjau Data Dummy</span>
                        </x-badge>
                    </div>

                    <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100 truncate">
                        Halo, {{ $member->name }}!
                    </h1>

                    <p class="text-sm text-slate-600 dark:text-slate-400">
                        Ini ringkasan aktivitas baca, artikel tersimpan, serta rekomendasi tema yang mungkin menarik untuk Anda.
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <a
                    href="{{ route('home') }}"
                    class="ui-btn-primary inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 dark:bg-indigo-500 px-4 py-2.5 text-sm font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 shadow-sm transition"
                >
                    <x-admin.icon name="book-open" class="w-4 h-4" />
                    <span>Jelajahi Artikel</span>
                </a>

                <button
                    type="button"
                    wire:click="setTab('saved')"
                    class="ui-btn-secondary inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-200/80 dark:bg-slate-800 px-4 py-2.5 text-sm font-medium text-slate-800 dark:text-slate-100 hover:bg-slate-300/70 dark:hover:bg-slate-700 transition"
                >
                    <x-admin.icon name="bookmark" class="w-4 h-4" />
                    <span>Tersimpan ({{ $stats['saved_count'] }})</span>
                </button>
            </div>
        </div>
    </section>

    {{-- Summary KPI Stats --}}
    <section aria-label="Ringkasan Statistik Baca" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-5 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    Artikel Disimpan
                </p>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-100 text-indigo-700 dark:bg-indigo-950/70 dark:text-indigo-300">
                    <x-admin.icon name="bookmark" class="w-4 h-4" />
                </span>
            </div>
            <p class="mt-2.5 text-3xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                {{ $stats['saved_count'] }}
            </p>
            <p class="mt-1.5 text-xs text-slate-600 dark:text-slate-400">
                Klik ikon simpan untuk mencoba tambah/hapus
            </p>
        </div>

        <div class="rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-5 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    Artikel Dibaca
                </p>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300">
                    <x-admin.icon name="book-open" class="w-4 h-4" />
                </span>
            </div>
            <p class="mt-2.5 text-3xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                {{ $stats['read_count'] }}
            </p>
            <p class="mt-1.5 text-xs text-slate-600 dark:text-slate-400">
                Target bulan ini: {{ $stats['monthly_goal'] }} artikel ({{ $stats['goal_percent'] }}%)
            </p>
        </div>

        <div class="rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-5 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    Total Waktu Baca
                </p>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-sky-100 text-sky-700 dark:bg-sky-950/70 dark:text-sky-300">
                    <x-admin.icon name="clock" class="w-4 h-4" />
                </span>
            </div>
            <p class="mt-2.5 text-3xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                {{ $stats['reading_time'] }}
            </p>
            <p class="mt-1.5 text-xs text-slate-600 dark:text-slate-400">
                Rata-rata 14 menit per artikel bulan ini
            </p>
        </div>

        <div class="rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-5 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    Runtunan Membaca
                </p>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-amber-100 text-amber-700 dark:bg-amber-950/70 dark:text-amber-300">
                    <x-admin.icon name="flame" class="w-4 h-4" />
                </span>
            </div>
            <p class="mt-2.5 text-3xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                {{ $stats['streak_days'] }} Hari
            </p>
            <p class="mt-1.5 text-xs text-slate-600 dark:text-slate-400">
                Rekor terbaik Anda: 12 hari berturut-turut
            </p>
        </div>
    </section>

    {{-- Interactive View Tabs --}}
    <div
        role="tablist"
        aria-label="Bagian Dashboard Member"
        class="flex flex-wrap items-center gap-2 border-b border-slate-300/80 dark:border-slate-800 pb-3"
    >
        @php
            $tabs = [
                ['id' => 'overview', 'label' => 'Ringkasan', 'icon' => 'sparkles', 'count' => null],
                ['id' => 'saved', 'label' => 'Artikel Disimpan', 'icon' => 'bookmark', 'count' => $stats['saved_count']],
                ['id' => 'history', 'label' => 'Riwayat Baca', 'icon' => 'clock', 'count' => count($readingHistory)],
            ];
        @endphp

        @foreach ($tabs as $tab)
            @php
                $isActive = $activeTab === $tab['id'];
            @endphp
            <button
                type="button"
                role="tab"
                aria-selected="{{ $isActive ? 'true' : 'false' }}"
                wire:click="setTab('{{ $tab['id'] }}')"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs sm:text-sm font-semibold transition {{ $isActive ? 'bg-indigo-600 text-slate-50 dark:bg-indigo-500 shadow-sm' : 'border border-slate-300/80 dark:border-slate-700 bg-[#f5f7fb] dark:bg-slate-900 text-slate-700 dark:text-slate-300 hover:bg-slate-200/80 dark:hover:bg-slate-800' }}"
            >
                <x-admin.icon :name="$tab['icon']" class="w-4 h-4" />
                <span>{{ $tab['label'] }}</span>
                @if ($tab['count'] !== null)
                    <span class="inline-flex items-center justify-center rounded-full px-2 py-0.5 text-[11px] font-bold {{ $isActive ? 'bg-white/20 text-slate-50' : 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300' }}">
                        {{ $tab['count'] }}
                    </span>
                @endif
            </button>
        @endforeach
    </div>

    {{-- Main Two-Column Content Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- Left Main Content --}}
        <div class="lg:col-span-8 space-y-6 min-w-0">
            @if ($activeTab === 'overview')
                {{-- Continue Reading --}}
                <x-card
                    title="Lanjutkan Membaca"
                    subtitle="Artikel yang terakhir Anda buka dan belum selesai dibaca."
                >
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @foreach ($continueReading as $item)
                            @php
                                $isSaved = in_array($item['id'], $savedIds, true);
                            @endphp
                            <article class="flex flex-col rounded-xl border border-slate-300/80 dark:border-slate-700/80 bg-[#e9eef5]/60 dark:bg-slate-800/60 overflow-hidden transition hover:border-indigo-400 dark:hover:border-indigo-500">
                                <div class="h-24 w-full bg-gradient-to-br {{ $item['gradient'] }} p-4 flex items-end justify-between">
                                    <span class="inline-flex items-center rounded-full bg-slate-950/35 backdrop-blur-sm px-2.5 py-0.5 text-[11px] font-semibold text-slate-50">
                                        {{ $item['category'] }}
                                    </span>
                                    <button
                                        type="button"
                                        wire:click="toggleSave({{ $item['id'] }})"
                                        aria-pressed="{{ $isSaved ? 'true' : 'false' }}"
                                        aria-label="{{ $isSaved ? 'Hapus dari artikel disimpan' : 'Simpan artikel' }}"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-slate-950/35 backdrop-blur-sm text-slate-50 hover:bg-slate-950/55 transition"
                                    >
                                        <x-admin.icon :name="$isSaved ? 'bookmark-filled' : 'bookmark'" class="w-4 h-4" />
                                    </button>
                                </div>

                                <div class="p-4 flex-1 flex flex-col gap-3">
                                    <div class="space-y-1">
                                        <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100 leading-snug">
                                            {{ $item['title'] }}
                                        </h3>
                                        <p class="text-xs text-slate-600 dark:text-slate-400">
                                            {{ $item['author'] }} &bull; {{ $item['read_time'] }}
                                        </p>
                                    </div>

                                    <div class="mt-auto space-y-1.5">
                                        <div class="flex items-center justify-between text-[11px] font-medium text-slate-600 dark:text-slate-400">
                                            <span>Progres baca</span>
                                            <span class="font-semibold text-indigo-600 dark:text-indigo-400">{{ $item['progress'] }}%</span>
                                        </div>
                                        <div class="h-2 w-full rounded-full bg-slate-300/80 dark:bg-slate-700 overflow-hidden">
                                            <div
                                                class="h-full rounded-full bg-indigo-600 dark:bg-indigo-500 transition-all"
                                                style="width: {{ $item['progress'] }}%"
                                            ></div>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </x-card>

                {{-- Personalized Recommendations --}}
                <x-card
                    title="Rekomendasi Menarik untuk Anda"
                    subtitle="Disesuaikan dengan {{ count($selectedTopics) }} tema pilihan Anda di panel kanan (data simulasi)."
                >
                    <x-slot:actions>
                        <button
                            type="button"
                            wire:click="setTab('saved')"
                            class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline"
                        >
                            <span>Lihat Tersimpan</span>
                            <x-admin.icon name="arrow-right" class="w-3.5 h-3.5" />
                        </button>
                    </x-slot:actions>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @foreach ($recommendedArticles as $article)
                            @php
                                $isSaved = in_array($article['id'], $savedIds, true);
                            @endphp
                            <article class="flex flex-col rounded-xl border border-slate-300/80 dark:border-slate-700/80 bg-[#f8fafc] dark:bg-slate-800/60 p-4 gap-3 transition hover:border-indigo-400 dark:hover:border-indigo-500">
                                <div class="flex items-center justify-between gap-2">
                                    <x-badge variant="accent">{{ $article['category'] }}</x-badge>
                                    <span class="text-[11px] text-slate-500 dark:text-slate-400">
                                        {{ $article['read_time'] }}
                                    </span>
                                </div>

                                <div class="space-y-1.5 flex-1">
                                    <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100 leading-snug">
                                        {{ $article['title'] }}
                                    </h3>
                                    <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed line-clamp-2">
                                        {{ $article['summary'] }}
                                    </p>
                                </div>

                                <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-200 dark:border-slate-700/80">
                                    <span class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                        {{ $article['author'] }} &bull; {{ $article['published_label'] }}
                                    </span>

                                    <button
                                        type="button"
                                        wire:click="toggleSave({{ $article['id'] }})"
                                        aria-pressed="{{ $isSaved ? 'true' : 'false' }}"
                                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-semibold transition {{ $isSaved ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/80 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800' : 'border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-200 hover:bg-slate-200/70 dark:hover:bg-slate-700' }}"
                                    >
                                        <x-admin.icon :name="$isSaved ? 'bookmark-filled' : 'bookmark'" class="w-3.5 h-3.5" />
                                        <span>{{ $isSaved ? 'Tersimpan' : 'Simpan' }}</span>
                                    </button>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </x-card>

                {{-- Weekly Reading Activity Chart --}}
                <x-card
                    title="Ringkasan Aktivitas 7 Hari Terakhir"
                    subtitle="Total {{ $weeklyTotalMinutes }} menit waktu membaca dalam minggu ini."
                >
                    <x-slot:actions>
                        <x-badge variant="success">
                            <x-admin.icon name="chart-bar" class="w-3.5 h-3.5" />
                            <span>Rata-rata {{ (int) round($weeklyTotalMinutes / 7) }} mnt/hari</span>
                        </x-badge>
                    </x-slot:actions>

                    <div class="grid grid-cols-7 gap-2 sm:gap-3 items-end h-40 pt-4">
                        @foreach ($weeklyActivity as $day)
                            @php
                                $heightPercent = $weeklyPeakMinutes > 0
                                    ? (int) max(14, round(($day['minutes'] / $weeklyPeakMinutes) * 100))
                                    : 14;
                                $isPeak = $day['minutes'] === $weeklyPeakMinutes;
                            @endphp
                            <div class="flex flex-col items-center gap-2 h-full justify-end group">
                                <span class="text-[10px] font-semibold text-slate-500 dark:text-slate-400">
                                    {{ $day['minutes'] }}m
                                </span>
                                <div class="w-full max-w-[44px] flex-1 flex items-end">
                                    <div
                                        title="{{ $day['day'] }}: {{ $day['minutes'] }} menit ({{ $day['articles'] }} artikel)"
                                        class="w-full rounded-t-lg transition-all {{ $isPeak ? 'bg-indigo-600 dark:bg-indigo-500' : 'bg-indigo-300/90 dark:bg-indigo-900 group-hover:bg-indigo-500 dark:group-hover:bg-indigo-600' }}"
                                        style="height: {{ $heightPercent }}%"
                                    ></div>
                                </div>
                                <span class="text-xs font-medium {{ $isPeak ? 'text-indigo-600 dark:text-indigo-400 font-semibold' : 'text-slate-600 dark:text-slate-400' }}">
                                    {{ $day['day'] }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </x-card>

                {{-- Reading Collections Summary --}}
                <x-card
                    title="Koleksi Bacaan Anda"
                    subtitle="Pengelompokan artikel tersimpan agar mudah dibaca ulang kapan saja."
                >
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        @foreach ($collections as $collection)
                            <div class="rounded-xl border border-slate-300/80 dark:border-slate-700/80 bg-[#e9eef5]/60 dark:bg-slate-800/60 p-4 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-100 text-indigo-700 dark:bg-indigo-950/70 dark:text-indigo-300">
                                        <x-admin.icon name="folder" class="w-4 h-4" />
                                    </span>
                                    <x-badge variant="neutral">{{ $collection['count'] }} artikel</x-badge>
                                </div>
                                <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                    {{ $collection['name'] }}
                                </h3>
                                <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                                    {{ $collection['description'] }}
                                </p>
                            </div>
                        @endforeach
                    </div>
                </x-card>
            @elseif ($activeTab === 'saved')
                {{-- Saved Articles Tab --}}
                <x-card
                    title="Daftar Artikel Disimpan"
                    subtitle="Anda memiliki {{ $stats['saved_count'] }} artikel tersimpan (dummy sementara)."
                >
                    @if ($savedCategories !== [])
                        <div class="flex flex-wrap items-center gap-2 mb-5">
                            <button
                                type="button"
                                wire:click="setSavedCategoryFilter('all')"
                                class="rounded-full px-3 py-1 text-xs font-semibold transition {{ $savedCategoryFilter === 'all' ? 'bg-indigo-600 text-slate-50 dark:bg-indigo-500' : 'border border-slate-300 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700' }}"
                            >
                                Semua ({{ $stats['saved_count'] }})
                            </button>

                            @foreach ($savedCategories as $slug => $label)
                                <button
                                    type="button"
                                    wire:click="setSavedCategoryFilter('{{ $slug }}')"
                                    class="rounded-full px-3 py-1 text-xs font-semibold transition {{ $savedCategoryFilter === $slug ? 'bg-indigo-600 text-slate-50 dark:bg-indigo-500' : 'border border-slate-300 dark:border-slate-700 bg-[#e9eef5] dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700' }}"
                                >
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>
                    @endif

                    @if ($filteredSavedArticles === [])
                        <div class="rounded-xl border border-dashed border-slate-300 dark:border-slate-700 bg-[#e9eef5]/50 dark:bg-slate-800/40 p-8 text-center space-y-3">
                            <span class="mx-auto inline-flex h-11 w-11 items-center justify-center rounded-full bg-slate-200 dark:bg-slate-800 text-slate-500 dark:text-slate-400">
                                <x-admin.icon name="bookmark" class="w-5 h-5" />
                            </span>
                            <div class="space-y-1">
                                <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                    Belum ada artikel tersimpan pada filter ini
                                </p>
                                <p class="text-xs text-slate-600 dark:text-slate-400">
                                    Kembali ke Ringkasan untuk menyimpan artikel rekomendasi atau pilih kategori lain.
                                </p>
                            </div>
                            <button
                                type="button"
                                wire:click="setTab('overview')"
                                class="ui-btn-primary inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 dark:bg-indigo-500 px-3.5 py-2 text-xs font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition"
                            >
                                Lihat Rekomendasi
                            </button>
                        </div>
                    @else
                        <div class="divide-y divide-slate-200 dark:divide-slate-800">
                            @foreach ($filteredSavedArticles as $saved)
                                <article class="py-4 first:pt-0 last:pb-0 flex flex-col sm:flex-row sm:items-center gap-4">
                                    <div class="h-16 w-full sm:w-28 rounded-xl bg-gradient-to-br {{ $saved['gradient'] }} shrink-0 flex items-end p-2">
                                        <span class="rounded-md bg-slate-950/35 px-1.5 py-0.5 text-[10px] font-semibold text-slate-50">
                                            {{ $saved['read_time'] }}
                                        </span>
                                    </div>

                                    <div class="flex-1 min-w-0 space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <x-badge variant="accent">{{ $saved['category'] }}</x-badge>
                                            <span class="text-[11px] text-slate-500 dark:text-slate-400">
                                                {{ $saved['saved_label'] }}
                                            </span>
                                        </div>
                                        <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                            {{ $saved['title'] }}
                                        </h3>
                                        <p class="text-xs text-slate-600 dark:text-slate-400 truncate">
                                            Oleh {{ $saved['author'] }}
                                        </p>
                                    </div>

                                    <button
                                        type="button"
                                        wire:click="toggleSave({{ $saved['id'] }})"
                                        class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/40 px-3 py-1.5 text-xs font-semibold text-red-700 dark:text-red-300 hover:bg-red-100 dark:hover:bg-red-950/70 transition shrink-0"
                                    >
                                        <x-admin.icon name="trash" class="w-3.5 h-3.5" />
                                        <span>Hapus</span>
                                    </button>
                                </article>
                            @endforeach
                        </div>
                    @endif
                </x-card>
            @else
                {{-- Reading History Tab --}}
                <x-card
                    title="Riwayat Baca Terakhir"
                    subtitle="Daftar artikel dummy yang baru-baru ini Anda baca lengkap dengan progres."
                >
                    <div class="divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($readingHistory as $entry)
                            @php
                                $isSaved = in_array($entry['id'], $savedIds, true);
                            @endphp
                            <article class="py-4 first:pt-0 last:pb-0 flex flex-col sm:flex-row sm:items-center gap-4">
                                <div class="flex-1 min-w-0 space-y-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-badge :variant="$entry['progress'] === 100 ? 'success' : 'warning'">
                                            {{ $entry['progress'] === 100 ? 'Selesai Dibaca' : 'Sedang Dibaca' }}
                                        </x-badge>
                                        <span class="text-[11px] font-medium text-slate-600 dark:text-slate-300">
                                            {{ $entry['category'] }}
                                        </span>
                                        <span class="text-[11px] text-slate-500 dark:text-slate-400">
                                            &bull; {{ $entry['read_at'] }}
                                        </span>
                                    </div>

                                    <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                        {{ $entry['title'] }}
                                    </h3>

                                    <div class="flex items-center gap-3 max-w-sm">
                                        <div class="h-1.5 flex-1 rounded-full bg-slate-300/80 dark:bg-slate-700 overflow-hidden">
                                            <div
                                                class="h-full rounded-full {{ $entry['progress'] === 100 ? 'bg-emerald-500' : 'bg-indigo-600 dark:bg-indigo-500' }}"
                                                style="width: {{ $entry['progress'] }}%"
                                            ></div>
                                        </div>
                                        <span class="text-[11px] font-semibold text-slate-600 dark:text-slate-400 shrink-0">
                                            {{ $entry['progress'] }}%
                                        </span>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    wire:click="toggleSave({{ $entry['id'] }})"
                                    aria-pressed="{{ $isSaved ? 'true' : 'false' }}"
                                    class="inline-flex items-center justify-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition shrink-0 {{ $isSaved ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/80 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800' : 'border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-200/70 dark:hover:bg-slate-800' }}"
                                >
                                    <x-admin.icon :name="$isSaved ? 'bookmark-filled' : 'bookmark'" class="w-3.5 h-3.5" />
                                    <span>{{ $isSaved ? 'Tersimpan' : 'Simpan' }}</span>
                                </button>
                            </article>
                        @endforeach
                    </div>
                </x-card>
            @endif
        </div>

        {{-- Right Sidebar --}}
        <aside class="lg:col-span-4 space-y-6">
            {{-- Interest Topics Picker --}}
            <x-card
                title="Tema Menarik untuk Anda"
                subtitle="Pilih topik favorit untuk menyesuaikan rekomendasi dummy."
            >
                <div class="flex flex-wrap gap-2">
                    @foreach ($topics as $topic)
                        @php
                            $selected = in_array($topic['slug'], $selectedTopics, true);
                        @endphp
                        <button
                            type="button"
                            wire:click="toggleTopic('{{ $topic['slug'] }}')"
                            aria-pressed="{{ $selected ? 'true' : 'false' }}"
                            class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold transition {{ $selected ? 'bg-indigo-600 text-slate-50 dark:bg-indigo-500 shadow-sm' : 'border border-slate-300 dark:border-slate-700 bg-[#e9eef5]/80 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:border-indigo-400 dark:hover:border-indigo-500' }}"
                        >
                            <span>{{ $topic['label'] }}</span>
                            <span class="text-[10px] {{ $selected ? 'text-indigo-100' : 'text-slate-500 dark:text-slate-400' }}">
                                {{ $topic['count'] }}
                            </span>
                        </button>
                    @endforeach
                </div>

                <x-slot:footer>
                    {{ count($selectedTopics) }} topik aktif dipilih &bull; Preferensi disimpan sementara di sesi tampilan.
                </x-slot:footer>
            </x-card>

            {{-- Monthly Reading Goal --}}
            <x-card
                title="Target Bacaan Bulan Ini"
                subtitle="Menjaga konsistensi membaca secara bertahap."
            >
                <div class="space-y-3">
                    <div class="flex items-end justify-between gap-2">
                        <div>
                            <p class="text-2xl font-bold text-slate-900 dark:text-slate-100">
                                {{ $stats['read_count'] }}<span class="text-sm font-medium text-slate-500 dark:text-slate-400"> / {{ $stats['monthly_goal'] }} artikel</span>
                            </p>
                        </div>
                        <x-badge variant="success">{{ $stats['goal_percent'] }}%</x-badge>
                    </div>

                    <div class="h-2.5 w-full rounded-full bg-slate-300/80 dark:bg-slate-700 overflow-hidden">
                        <div
                            class="h-full rounded-full bg-gradient-to-r from-indigo-600 to-emerald-500 dark:from-indigo-500 dark:to-emerald-400"
                            style="width: {{ $stats['goal_percent'] }}%"
                        ></div>
                    </div>

                    <p class="text-xs text-slate-600 dark:text-slate-400">
                        Tinggal <strong class="text-slate-900 dark:text-slate-100">{{ max(0, $stats['monthly_goal'] - $stats['read_count']) }} artikel lagi</strong> untuk mencapai target bulan ini.
                    </p>
                </div>
            </x-card>

            {{-- Account & Linked Social Providers --}}
            <x-card
                title="Akun & Koneksi Sosial"
                subtitle="{{ $member->email ?: 'Terhubung melalui akun sosial tanpa email' }}"
            >
                <div class="space-y-4">
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5]/70 dark:bg-slate-800/70 p-3">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-slate-900 dark:text-slate-100 truncate">
                                {{ $member->name }}
                            </p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                ID Subjek: <span class="font-mono">{{ $profilePayload['sub'] }}</span>
                            </p>
                        </div>
                        <x-badge variant="accent" class="shrink-0">
                            {{ strtoupper($member->sso_provider ?: 'passport') }}
                        </x-badge>
                    </div>

                    <div class="space-y-2">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                            Akun Sosial Terhubung
                        </p>

                        <div class="space-y-2">
                            @foreach ($providers as $provider)
                                @php
                                    $linked = $linkedProviders->get($provider->value);
                                @endphp
                                <div class="flex items-center justify-between gap-3 rounded-lg border border-slate-300/80 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-800/60 px-3 py-2">
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold text-slate-800 dark:text-slate-100">
                                            {{ $provider->label() }}
                                        </p>
                                        @if ($linked && $linked->provider_email)
                                            <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                                {{ $linked->provider_email }}
                                            </p>
                                        @endif
                                    </div>

                                    @if ($linked)
                                        <x-badge variant="success">Terhubung</x-badge>
                                    @else
                                        <a
                                            href="{{ route('member.social.redirect', ['provider' => $provider->value]) }}"
                                            class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline shrink-0"
                                        >
                                            <x-admin.icon name="link" class="w-3 h-3" />
                                            <span>Hubungkan</span>
                                        </a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="pt-1 flex flex-col gap-2">
                        <x-button
                            type="button"
                            variant="danger"
                            class="w-full"
                            wire:click="logout"
                            loadingTarget="logout"
                        >
                            <span wire:loading.remove wire:target="logout" class="inline-flex items-center justify-center gap-2 whitespace-nowrap">
                                <x-admin.icon name="logout" class="w-4 h-4" />
                                <span>Keluar dari Akun</span>
                            </span>
                            <span wire:loading wire:target="logout" class="inline-flex items-center justify-center gap-2 whitespace-nowrap">
                                Mengakhiri sesi...
                            </span>
                        </x-button>
                    </div>
                </div>
            </x-card>
        </aside>
    </div>
</div>
