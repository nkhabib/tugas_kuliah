@props([
    'siteSettings',
])

@php
    $siteName = $siteSettings->site_name ?? 'Portal Editorial';
    $contactEmail = $siteSettings->contact_email ?: 'nur.m.khabib@outlook.com';
    $whatsappUrl = $siteSettings->whatsappUrl();
    $joinMailUrl = 'mailto:'.$contactEmail.'?subject='.rawurlencode('Gabung dengan '.$siteName);
@endphp

<dialog
    id="join-dialog"
    aria-labelledby="join-dialog-title"
    class="pub-dialog m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-slate-300 dark:border-slate-600 bg-[#f8fafc] dark:bg-slate-800 p-0 text-slate-900 dark:text-slate-100 shadow-2xl"
>
    <div class="flex items-start justify-between gap-4 border-b border-slate-200 dark:border-slate-700 px-5 py-4">
        <div>
            <h2 id="join-dialog-title" class="text-base font-bold text-slate-900 dark:text-slate-100">
                Gabung dengan {{ $siteName }}
            </h2>
            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                Hubungi tim redaksi untuk bergabung sebagai kontributor atau kerja sama iklan.
            </p>
        </div>
        <button
            type="button"
            id="close-join-dialog"
            aria-label="Tutup dialog"
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-200 dark:hover:bg-slate-700 hover:text-slate-900 dark:hover:text-slate-100 transition"
        >
            <x-admin.icon name="close" class="w-4 h-4" />
        </button>
    </div>

    <div class="p-5 space-y-4">
        <p class="text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
            Daftar sebagai member untuk mengakses layanan website &amp; mobile, atau hubungi tim redaksi untuk bergabung sebagai kontributor dan kerja sama iklan.
        </p>

        <div class="grid grid-cols-2 gap-2.5">
            <a
                href="{{ route('member.login') }}"
                class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-slate-100 dark:bg-slate-700/70 px-4 py-2.5 text-sm font-semibold text-slate-800 dark:text-slate-100 hover:bg-slate-200 dark:hover:bg-slate-700 transition"
            >
                <span>Masuk</span>
            </a>

            <a
                href="{{ route('member.register') }}"
                class="pub-btn inline-flex w-full items-center justify-center gap-2 rounded-xl bg-indigo-600 dark:bg-indigo-500 px-4 py-2.5 text-sm font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition"
            >
                <span>Daftar Member</span>
            </a>
        </div>

        <div class="relative flex items-center py-0.5">
            <div class="grow border-t border-slate-200 dark:border-slate-700"></div>
            <span class="mx-2.5 shrink-0 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                Kontak Redaksi
            </span>
            <div class="grow border-t border-slate-200 dark:border-slate-700"></div>
        </div>

        <div class="flex flex-col gap-2.5">
            <a
                href="{{ $joinMailUrl }}"
                class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-indigo-300 dark:border-indigo-700 bg-indigo-50 dark:bg-indigo-950/50 px-4 py-2.5 text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 transition"
            >
                <x-admin.icon name="mail" class="w-4 h-4" />
                <span>Kirim Email ke Redaksi</span>
            </a>

            @if ($whatsappUrl)
                <a
                    href="{{ $whatsappUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-emerald-300 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 px-4 py-2.5 text-sm font-semibold text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 transition"
                >
                    <x-admin.icon name="phone" class="w-4 h-4" />
                    <span>Hubungi via WhatsApp</span>
                </a>
            @endif
        </div>

        <p class="text-center text-xs text-slate-500 dark:text-slate-400">
            Email: <span class="font-medium text-slate-700 dark:text-slate-300">{{ $contactEmail }}</span>
        </p>
    </div>
</dialog>
