@extends('layouts.public')

@php
    $siteName = $siteSettings->site_name ?? 'Portal Editorial';
    $contactEmail = $siteSettings->contact_email ?: 'nur.m.khabib@outlook.com';
    $whatsappUrl = $siteSettings->whatsappUrl();
    $deletionMailUrl = 'mailto:'.$contactEmail.'?subject='.rawurlencode('Permintaan Penghapusan Akun & Data - '.$siteName);
@endphp

@section('content')
    <article class="pub-card max-w-4xl mx-auto rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-6 sm:p-10 shadow-sm space-y-6">
        <header class="border-b border-slate-300/80 dark:border-slate-800 pb-5 space-y-2">
            <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">
                Informasi Legal &amp; Privasi
            </p>
            <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                Petunjuk Penghapusan Data Pengguna
            </h1>
            <p class="text-sm text-slate-600 dark:text-slate-400">
                Panduan resmi untuk mencabut akses login sosial dan meminta penghapusan akun serta data pribadi Anda di {{ $siteName }}.
            </p>
        </header>

        <div class="space-y-6 text-sm leading-relaxed text-slate-700 dark:text-slate-300">
            <section class="space-y-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">1. Mengajukan Penghapusan Data Akun</h2>
                <p>
                    Anda dapat meminta penghapusan seluruh data akun member Anda (profil, email, tautan akun sosial, dan token akses aktif) dengan mengirimkan permintaan ke tim pengelola kami:
                </p>
                <ol class="list-decimal pl-5 space-y-1.5">
                    <li>
                        Kirim email ke
                        <a href="{{ $deletionMailUrl }}" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">{{ $contactEmail }}</a>
                        dengan subjek <strong>Permintaan Penghapusan Akun &amp; Data - {{ $siteName }}</strong>.
                    </li>
                    <li>Sertakan alamat email akun member Anda atau nama pengguna/provider login (Google, GitHub, Facebook, atau Instagram) yang pernah digunakan.</li>
                    <li>Tim kami akan memverifikasi kepemilikan akun dan menyelesaikan penghapusan data dalam waktu maksimal <strong>7 hari kerja</strong>, lalu mengirimkan konfirmasi melalui email.</li>
                </ol>
                <div class="pt-2 flex flex-wrap gap-2.5">
                    <a
                        href="{{ $deletionMailUrl }}"
                        class="pub-btn inline-flex items-center justify-center rounded-xl bg-indigo-600 dark:bg-indigo-500 px-4 py-2 text-xs sm:text-sm font-semibold text-slate-50 hover:bg-indigo-700 dark:hover:bg-indigo-400 transition"
                    >
                        Kirim Email Permintaan Hapus Data
                    </a>
                    @if ($whatsappUrl)
                        <a
                            href="{{ $whatsappUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center justify-center rounded-xl border border-emerald-300 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 px-4 py-2 text-xs sm:text-sm font-semibold text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 transition"
                        >
                            Hubungi via WhatsApp
                        </a>
                    @endif
                </div>
            </section>

            <section class="space-y-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">2. Mencabut Akses dari Akun Facebook</h2>
                <p>Jika Anda sebelumnya masuk menggunakan <strong>Facebook Login</strong>, Anda juga dapat mencabut izin aplikasi langsung dari akun Facebook Anda:</p>
                <ol class="list-decimal pl-5 space-y-1">
                    <li>Buka <strong>Pengaturan &amp; Privasi</strong> &rarr; <strong>Pengaturan</strong> pada akun Facebook Anda.</li>
                    <li>Pilih menu <strong>Aplikasi dan Situs Web</strong> (<em>Apps and Websites</em>).</li>
                    <li>Temukan aplikasi <strong>{{ $siteName }}</strong>, lalu klik <strong>Hapus</strong> (<em>Remove</em>).</li>
                </ol>
            </section>

            <section class="space-y-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">3. Mencabut Akses dari Google, GitHub, atau Instagram</h2>
                <ul class="list-disc pl-5 space-y-1">
                    <li><strong>Google (Gmail):</strong> Buka <em>Google Account</em> &rarr; <em>Security</em> &rarr; <em>Your connections to third-party apps &amp; services</em> &rarr; pilih {{ $siteName }} &rarr; hapus koneksi.</li>
                    <li><strong>GitHub:</strong> Buka <em>Settings</em> &rarr; <em>Applications</em> &rarr; <em>Authorized OAuth Apps</em> &rarr; pilih {{ $siteName }} &rarr; klik <em>Revoke</em>.</li>
                    <li><strong>Instagram:</strong> Buka <em>Settings</em> &rarr; <em>Website permissions</em> &rarr; <em>Apps and websites</em> &rarr; hapus {{ $siteName }}.</li>
                </ul>
            </section>

            <section class="space-y-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">4. Data yang Dihapus &amp; Retensi Keamanan</h2>
                <p>
                    Setelah permintaan disetujui, kami menghapus data profil member, catatan akun sosial tertaut (<code>member_social_accounts</code>), sesi login aktif, dan token akses terkait. Catatan log audit keamanan sistem yang bersifat teknis dapat disimpan secara terbatas sesuai kebijakan retensi log keamanan.
                </p>
            </section>
        </div>

        <footer class="pt-4 border-t border-slate-300/80 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3 text-xs">
            <a href="{{ route('legal.privacy') }}" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                &larr; Kebijakan Privasi
            </a>
            <a href="{{ route('home') }}" class="font-medium text-slate-600 dark:text-slate-400 hover:underline">
                Kembali ke Beranda
            </a>
        </footer>
    </article>
@endsection
