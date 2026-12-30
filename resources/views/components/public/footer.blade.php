@props([
    'siteSettings',
])

@php
    $siteName = $siteSettings->site_name ?? 'Portal Editorial';
    $description = $siteSettings->description ?: 'Portal berita, artikel, dan informasi terkini pilihan redaksi.';
    $logoUrl = $siteSettings->logoUrl();
    $logoDarkUrl = $siteSettings->logoDarkUrl() ?: $logoUrl;
    $contactEmail = $siteSettings->contact_email ?: 'nur.m.khabib@outlook.com';
    $contactPhone = $siteSettings->contact_phone;
    $whatsappNumber = $siteSettings->whatsapp_number;
    $whatsappUrl = $siteSettings->whatsappUrl();
    $operationalHours = $siteSettings->operational_hours;
    $address = $siteSettings->address;
    $mapsUrl = \App\Models\SiteSetting::sanitizeExternalUrl($siteSettings->maps_url);
    $footerText = $siteSettings->footer_text ?: $description;
    $copyrightText = $siteSettings->resolvedCopyright();
    $socialLinks = $siteSettings->socialLinks();
@endphp

<footer class="pub-footer mt-8 border-t border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900">
    <div class="pub-container max-w-7xl mx-auto px-4 sm:px-6 py-8 grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="space-y-2">
            <div class="flex items-center gap-2.5">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $siteName }}" loading="lazy" decoding="async" class="h-8 max-w-[140px] object-contain dark:hidden">
                    <img src="{{ $logoDarkUrl }}" alt="{{ $siteName }}" loading="lazy" decoding="async" class="h-8 max-w-[140px] object-contain hidden dark:block">
                @else
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 dark:bg-indigo-500 text-xs font-bold text-slate-50">
                        {{ $siteSettings->initials() }}
                    </span>
                @endif
                <p class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ $siteName }}</p>
            </div>
            <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">{{ $footerText }}</p>
        </div>

        <div class="space-y-2">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Kontak & Redaksi</p>
            <div class="space-y-1.5 text-xs text-slate-600 dark:text-slate-400">
                <p class="font-medium text-slate-800 dark:text-slate-200">Nur Mukhammad Khabib</p>
                <p>
                    <a href="mailto:{{ $contactEmail }}" class="text-indigo-600 dark:text-indigo-400 hover:underline break-all">
                        {{ $contactEmail }}
                    </a>
                </p>
                @if ($contactPhone)
                    <p>{{ $contactPhone }}</p>
                @endif
                @if ($whatsappNumber && $whatsappUrl)
                    <p>
                        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="text-emerald-700 dark:text-emerald-400 hover:underline">
                            WhatsApp: {{ $whatsappNumber }}
                        </a>
                    </p>
                @endif
                @if ($operationalHours)
                    <p>{{ $operationalHours }}</p>
                @endif
            </div>
        </div>

        <div class="space-y-2 md:text-right">
            @if ($socialLinks !== [])
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Ikuti Kami</p>
                <div class="flex flex-wrap md:justify-end gap-1.5">
                    @foreach ($socialLinks as $social)
                        <a
                            href="{{ $social['url'] }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center rounded-lg border border-slate-300 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-800 px-2.5 py-1 text-xs font-medium text-slate-700 dark:text-slate-200 hover:border-indigo-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                        >
                            {{ $social['label'] }}
                        </a>
                    @endforeach
                </div>
            @endif
            <div class="pt-2 text-xs text-slate-500 dark:text-slate-400 space-y-1">
                <p class="flex flex-wrap md:justify-end items-center gap-x-2 gap-y-1">
                    <a href="{{ route('legal.privacy') }}" class="text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 hover:underline">Kebijakan Privasi</a>
                    <span aria-hidden="true">&bull;</span>
                    <a href="{{ route('legal.data-deletion') }}" class="text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 hover:underline">Hapus Data</a>
                </p>
                <p>{{ $copyrightText }}</p>
                @if ($address)
                    <p>{{ $address }}</p>
                    @if ($mapsUrl)
                        <a href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-indigo-600 dark:text-indigo-400 hover:underline">
                            <x-admin.icon name="map-pin" class="w-3.5 h-3.5" />
                            <span>Lihat Lokasi</span>
                        </a>
                    @endif
                @endif
            </div>
        </div>
    </div>
</footer>
