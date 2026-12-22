@php
    $siteName = $siteSettings->site_name ?? 'Portal Editorial';
    $tagline = $siteSettings->tagline;
    $description = $siteSettings->description ?: 'Website ini masih dalam tahap pengembangan dan penyempurnaan. Konten serta fitur lengkap akan segera tersedia.';
    $logoUrl = $siteSettings->logoUrl();
    $logoDarkUrl = $siteSettings->logoDarkUrl() ?: $logoUrl;
    $iconUrl = $siteSettings->iconUrl();
    $contactEmail = $siteSettings->contact_email ?: 'nur.m.khabib@outlook.com';
    $contactPhone = $siteSettings->contact_phone;
    $whatsappNumber = $siteSettings->whatsapp_number;
    $whatsappUrl = $siteSettings->whatsappUrl();
    $operationalHours = $siteSettings->operational_hours;
    $address = $siteSettings->address;
    $mapsUrl = \App\Models\SiteSetting::sanitizeExternalUrl($siteSettings->maps_url);
    $footerText = $siteSettings->footer_text ?: 'Website ini masih dalam tahap pengembangan dan penyempurnaan. Konten serta fitur lengkap akan segera tersedia.';
    $copyrightText = $siteSettings->resolvedCopyright();
    $socialLinks = $siteSettings->socialLinks();
    $metaTitle = $siteSettings->meta_title ?: 'Dalam Tahap Development - '.$siteName;
    $metaDescription = $siteSettings->meta_description ?: $description;
    $metaKeywords = $siteSettings->meta_keywords;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="{{ $metaDescription }}">
        @if ($metaKeywords)
            <meta name="keywords" content="{{ $metaKeywords }}">
        @endif

        @if ($iconUrl)
            <link rel="icon" href="{{ $iconUrl }}">
        @endif

        <title>{{ $metaTitle }}</title>

        <x-theme-script />

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @else
            <style>
                *, *::before, *::after { box-sizing: border-box; }
                :root {
                    color-scheme: light;
                    --bg-page: #e9eef5;
                    --bg-surface: #f5f7fb;
                    --bg-card: #f8fafc;
                    --text-main: #0f172a;
                    --text-muted: #475569;
                    --border-color: #cbd5e1;
                    --accent: #4f46e5;
                    --accent-hover: #4338ca;
                }
                html.dark {
                    color-scheme: dark;
                    --bg-page: #0b1120;
                    --bg-surface: #111827;
                    --bg-card: #1e293b;
                    --text-main: #e2e8f0;
                    --text-muted: #94a3b8;
                    --border-color: #293548;
                    --accent: #6366f1;
                    --accent-hover: #4f46e5;
                }
                body {
                    margin: 0;
                    min-height: 100vh;
                    display: flex;
                    flex-direction: column;
                    font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                    background: var(--bg-page);
                    color: var(--text-main);
                    -webkit-font-smoothing: antialiased;
                }
                a { color: inherit; text-decoration: none; }
                .pub-container { width: 100%; max-width: 64rem; margin-inline: auto; padding-inline: 1.5rem; }
                .pub-header { padding-block: 1.25rem; border-bottom: 1px solid var(--border-color); background: var(--bg-surface); }
                .pub-main { flex: 1 1 0%; padding-block: 3rem; display: flex; align-items: center; }
                .pub-card { border: 1px solid var(--border-color); background: var(--bg-surface); border-radius: 1rem; padding: 2rem; box-shadow: 0 10px 25px -10px rgb(15 23 42 / 0.12); }
                .pub-subcard { border: 1px solid var(--border-color); background: var(--bg-card); border-radius: 0.75rem; padding: 1.25rem; }
                .pub-btn { display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.625rem 1.25rem; border-radius: 0.5rem; background: var(--accent); color: #f8fafc; font-size: 0.875rem; font-weight: 500; }
                .pub-btn:hover { background: var(--accent-hover); }
                .pub-footer { border-top: 1px solid var(--border-color); background: var(--bg-surface); padding-block: 2rem; }
                .hidden { display: none; }
            </style>
        @endif
    </head>
    <body class="min-h-screen flex flex-col bg-[#e9eef5] text-slate-900 dark:bg-slate-950 dark:text-slate-200 antialiased">
        {{-- Public Header --}}
        <header class="pub-header border-b border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb]/90 dark:bg-slate-900/90 backdrop-blur-sm">
            <div class="pub-container max-w-5xl mx-auto px-4 sm:px-6 py-4 flex items-center justify-between gap-4">
                <a href="{{ url('/') }}" class="flex items-center gap-3 min-w-0">
                    @if ($logoUrl)
                        <img src="{{ $logoUrl }}" alt="{{ $siteName }}" class="h-10 max-w-[160px] object-contain dark:hidden">
                        <img src="{{ $logoDarkUrl }}" alt="{{ $siteName }}" class="h-10 max-w-[160px] object-contain hidden dark:block">
                    @else
                        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-600 dark:bg-indigo-500 text-sm font-bold text-slate-50">
                            {{ $siteSettings->initials() }}
                        </span>
                    @endif
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">{{ $siteName }}</p>
                        @if ($tagline)
                            <p class="text-xs text-slate-600 dark:text-slate-400 truncate">{{ $tagline }}</p>
                        @endif
                    </div>
                </a>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        id="public-theme-toggle"
                        aria-label="Ubah tema tampilan"
                        class="inline-flex items-center gap-2 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-700 transition cursor-pointer"
                    >
                        <span class="dark:hidden inline-flex items-center gap-1.5">
                            <x-admin.icon name="moon" class="w-4 h-4" />
                            <span class="hidden sm:inline">Dark</span>
                        </span>
                        <span class="hidden dark:inline-flex items-center gap-1.5">
                            <x-admin.icon name="sun" class="w-4 h-4" />
                            <span class="hidden sm:inline">Light</span>
                        </span>
                    </button>
                </div>
            </div>
        </header>

        {{-- Main Content --}}
        <main class="pub-main flex-1 flex items-center py-10 sm:py-16">
            <div class="pub-container max-w-5xl mx-auto px-4 sm:px-6 w-full">
                <div class="pub-card rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 shadow-lg overflow-hidden grid grid-cols-1 lg:grid-cols-5">
                    <div class="lg:col-span-3 p-6 sm:p-10 flex flex-col gap-6">
                        <div>
                            <div class="inline-flex items-center gap-2 px-3 py-1 mb-4 rounded-full border border-indigo-200 dark:border-indigo-900 bg-indigo-50 dark:bg-indigo-950/70 text-indigo-700 dark:text-indigo-300 text-xs font-medium">
                                <span class="h-2 w-2 rounded-full bg-indigo-600 dark:bg-indigo-400" aria-hidden="true"></span>
                                <span>Dalam Tahap Development</span>
                            </div>

                            <h1 class="text-2xl sm:text-3xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                                Website Sedang Dalam Tahap Development
                            </h1>
                            <p class="mt-3 text-sm sm:text-base text-slate-600 dark:text-slate-400 leading-relaxed">
                                {{ $description }}
                            </p>
                        </div>

                        <section aria-labelledby="owner-info-heading" class="pub-subcard rounded-xl border border-slate-300/80 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-800/70 p-5">
                            <h2 id="owner-info-heading" class="mb-3 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                Pemilik & Informasi Kontak
                            </h2>
                            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                                <div>
                                    <dt class="text-xs text-slate-500 dark:text-slate-400">Nama</dt>
                                    <dd class="mt-0.5 font-semibold text-slate-900 dark:text-slate-100">
                                        Nur Mukhammad Khabib
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500 dark:text-slate-400">Kontak Email</dt>
                                    <dd class="mt-0.5">
                                        <a href="mailto:{{ $contactEmail }}" class="font-medium text-indigo-600 dark:text-indigo-400 hover:underline break-all">
                                            {{ $contactEmail }}
                                        </a>
                                    </dd>
                                </div>
                                @if ($contactPhone)
                                    <div>
                                        <dt class="text-xs text-slate-500 dark:text-slate-400">Telepon</dt>
                                        <dd class="mt-0.5 font-medium text-slate-800 dark:text-slate-200">{{ $contactPhone }}</dd>
                                    </div>
                                @endif
                                @if ($whatsappNumber && $whatsappUrl)
                                    <div>
                                        <dt class="text-xs text-slate-500 dark:text-slate-400">WhatsApp</dt>
                                        <dd class="mt-0.5">
                                            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="font-medium text-emerald-700 dark:text-emerald-400 hover:underline">
                                                {{ $whatsappNumber }}
                                            </a>
                                        </dd>
                                    </div>
                                @endif
                                @if ($operationalHours)
                                    <div class="sm:col-span-2">
                                        <dt class="text-xs text-slate-500 dark:text-slate-400">Jam Operasional</dt>
                                        <dd class="mt-0.5 text-slate-700 dark:text-slate-300">{{ $operationalHours }}</dd>
                                    </div>
                                @endif
                                @if ($address)
                                    <div class="sm:col-span-2">
                                        <dt class="text-xs text-slate-500 dark:text-slate-400">Alamat</dt>
                                        <dd class="mt-0.5 text-slate-700 dark:text-slate-300 leading-relaxed">{{ $address }}</dd>
                                        @if ($mapsUrl)
                                            <a href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer" class="mt-1.5 inline-flex items-center gap-1 text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline">
                                                <x-admin.icon name="map-pin" class="w-3.5 h-3.5" />
                                                <span>Lihat di Google Maps</span>
                                            </a>
                                        @endif
                                    </div>
                                @endif
                            </dl>
                        </section>

                        <div class="flex flex-wrap items-center gap-3">
                            <a
                                href="mailto:{{ $contactEmail }}"
                                class="pub-btn inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 dark:bg-indigo-500 px-5 py-2.5 text-sm font-medium text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition"
                            >
                                <x-admin.icon name="mail" class="w-4 h-4" />
                                <span>Hubungi Pemilik</span>
                            </a>

                            @if ($whatsappUrl)
                                <a
                                    href="{{ $whatsappUrl }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-200/70 dark:bg-slate-800 px-5 py-2.5 text-sm font-medium text-slate-800 dark:text-slate-100 hover:bg-slate-300/70 dark:hover:bg-slate-700 transition"
                                >
                                    <x-admin.icon name="phone" class="w-4 h-4" />
                                    <span>Chat WhatsApp</span>
                                </a>
                            @endif
                        </div>
                    </div>

                    <div class="lg:col-span-2 bg-indigo-50/70 dark:bg-slate-800/60 border-t lg:border-t-0 lg:border-l border-slate-300/80 dark:border-slate-800 p-8 flex flex-col items-center justify-center text-center gap-4">
                        @if ($logoUrl)
                            <img src="{{ $logoUrl }}" alt="{{ $siteName }}" class="max-h-20 max-w-[200px] object-contain dark:hidden">
                            <img src="{{ $logoDarkUrl }}" alt="{{ $siteName }}" class="max-h-20 max-w-[200px] object-contain hidden dark:block">
                        @else
                            <div class="inline-flex h-16 w-16 items-center justify-center rounded-2xl bg-indigo-600/10 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400">
                                <x-admin.icon name="globe" class="w-9 h-9" />
                            </div>
                        @endif

                        <div>
                            <p class="text-lg font-semibold text-slate-900 dark:text-slate-100">Segera Hadir</p>
                            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                                Under Development &bull; {{ $siteName }}
                            </p>
                        </div>

                        @if ($socialLinks !== [])
                            <div class="mt-2 flex flex-wrap items-center justify-center gap-2">
                                @foreach ($socialLinks as $social)
                                    <a
                                        href="{{ $social['url'] }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center rounded-lg border border-slate-300 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-900 px-3 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:border-indigo-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                                    >
                                        {{ $social['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </main>

        {{-- Public Footer --}}
        <footer class="pub-footer border-t border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900">
            <div class="pub-container max-w-5xl mx-auto px-4 sm:px-6 py-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="max-w-xl">
                    <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $siteName }}</p>
                    <p class="mt-1 text-xs text-slate-600 dark:text-slate-400 leading-relaxed">{{ $footerText }}</p>
                </div>

                <div class="text-xs text-slate-500 dark:text-slate-400 sm:text-right">
                    <p>{{ $copyrightText }}</p>
                    @if ($address)
                        <p class="mt-1">{{ $address }}</p>
                    @endif
                </div>
            </div>
        </footer>

        <script>
            (function () {
                const btn = document.getElementById('public-theme-toggle');
                if (!btn) return;
                const syncLabel = () => {
                    const isDark = document.documentElement.classList.contains('dark');
                    btn.setAttribute('aria-label', isDark ? 'Ubah ke mode terang' : 'Ubah ke mode gelap');
                    btn.setAttribute('title', isDark ? 'Mode Terang' : 'Mode Gelap');
                };
                syncLabel();
                btn.addEventListener('click', () => {
                    const isDark = !document.documentElement.classList.contains('dark');
                    localStorage.setItem('theme', isDark ? 'dark' : 'light');
                    document.documentElement.classList.toggle('dark', isDark);
                    document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
                    syncLabel();
                });
            })();
        </script>
    </body>
</html>
