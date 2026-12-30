@extends('layouts.public')

@php
    $siteName = $siteSettings->site_name ?? 'Portal Editorial';
    $contactEmail = $siteSettings->contact_email ?: 'nur.m.khabib@outlook.com';
    $whatsappUrl = $siteSettings->whatsappUrl();
    $updatedLabel = $siteSettings->updated_at?->translatedFormat('d F Y') ?? '29 Desember 2026';
@endphp

@section('content')
    <article class="pub-card max-w-4xl mx-auto rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 p-6 sm:p-10 shadow-sm space-y-6">
        <header class="border-b border-slate-300/80 dark:border-slate-800 pb-5 space-y-2">
            <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">
                Informasi Legal
            </p>
            <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                Kebijakan Privasi
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400">
                Terakhir diperbarui: {{ $updatedLabel }} &bull; Berlaku untuk seluruh layanan {{ $siteName }}
            </p>
        </header>

        <div class="space-y-6 text-sm leading-relaxed text-slate-700 dark:text-slate-300">
            <section class="space-y-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">1. Data yang Kami Kumpulkan</h2>
                <p>
                    Saat Anda mendaftar atau masuk sebagai member di <strong>{{ $siteName }}</strong>—baik melalui formulir email maupun layanan login pihak ketiga seperti Google (Gmail), GitHub, Facebook, atau Instagram—kami hanya mengumpulkan data profil dasar yang diperlukan untuk autentikasi akun:
                </p>
                <ul class="list-disc pl-5 space-y-1">
                    <li>Nama tampilan dan/atau username.</li>
                    <li>Alamat email (apabila tersedia dan diberikan oleh penyedia login).</li>
                    <li>Foto profil / URL avatar (opsional, dari penyedia login).</li>
                    <li>ID unik penyedia autentikasi untuk menautkan akun member secara aman.</li>
                    <li>Data teknis keamanan seperti alamat IP, user-agent browser, dan catatan aktivitas login/logout.</li>
                </ul>
                <p>
                    Kami <strong>tidak</strong> menyimpan token akses mentah (<em>access token</em> / <em>refresh token</em>) milik penyedia login pihak ketiga di dalam basis data kami.
                </p>
            </section>

            <section class="space-y-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">2. Tujuan Penggunaan Data</h2>
                <ul class="list-disc pl-5 space-y-1">
                    <li>Membuat, memverifikasi, dan mengelola akun member Anda di website maupun aplikasi terhubung.</li>
                    <li>Mengirim email verifikasi akun untuk registrasi menggunakan alamat email.</li>
                    <li>Menjaga keamanan layanan, mencegah penyalahgunaan, dan mencatat log audit autentikasi.</li>
                    <li>Menampilkan informasi profil akun Anda pada halaman akun member.</li>
                </ul>
                <p>
                    Kami <strong>tidak menjual, menyewakan, atau memperdagangkan</strong> data pribadi pengguna kepada pihak ketiga mana pun.
                </p>
            </section>

            <section class="space-y-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">3. Cookie &amp; Sesi</h2>
                <p>
                    Layanan ini menggunakan cookie sesi fungsional dan perlindungan CSRF untuk menjaga agar Anda tetap masuk dengan aman, serta menyimpan preferensi tampilan (mode terang/gelap) pada penyimpanan lokal browser Anda.
                </p>
            </section>

            <section class="space-y-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">4. Keamanan Penyimpanan Data</h2>
                <p>
                    Password disimpan menggunakan algoritma hash satu arah yang aman, tautan verifikasi email dilindungi tanda tangan digital berbatas waktu, dan akses API dilindungi menggunakan protokol OAuth 2.0.
                </p>
            </section>

            <section class="space-y-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">5. Hak Anda &amp; Penghapusan Data</h2>
                <p>
                    Anda berhak meminta akses, perbaikan, maupun penghapusan akun serta data pribadi Anda kapan saja. Panduan lengkap penghapusan data tersedia pada halaman
                    <a href="{{ route('legal.data-deletion') }}" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                        Petunjuk Penghapusan Data
                    </a>.
                </p>
            </section>

            <section class="space-y-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">6. Kontak Kami</h2>
                <p>
                    Jika Anda memiliki pertanyaan mengenai Kebijakan Privasi ini, silakan hubungi pengelola <strong>{{ $siteName }}</strong> melalui:
                </p>
                <ul class="list-disc pl-5 space-y-1">
                    <li>Email: <a href="mailto:{{ $contactEmail }}" class="font-medium text-indigo-600 dark:text-indigo-400 hover:underline">{{ $contactEmail }}</a></li>
                    @if ($whatsappUrl)
                        <li>WhatsApp: <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="font-medium text-emerald-700 dark:text-emerald-400 hover:underline">Hubungi via WhatsApp</a></li>
                    @endif
                </ul>
            </section>
        </div>

        <footer class="pt-4 border-t border-slate-300/80 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3 text-xs">
            <a href="{{ route('home') }}" class="font-medium text-slate-600 dark:text-slate-400 hover:underline">
                &larr; Kembali ke Beranda
            </a>
            <a href="{{ route('legal.data-deletion') }}" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                Petunjuk Penghapusan Data &rarr;
            </a>
        </footer>
    </article>
@endsection
