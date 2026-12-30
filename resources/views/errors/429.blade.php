@include('errors.layout', [
    'code' => 429,
    'variant' => 'warning',
    'icon' => 'clock',
    'title' => 'Terlalu Banyak Permintaan',
    'message' => 'Anda telah mencapai batas maksimal 60 permintaan per menit. Silakan tunggu beberapa saat sebelum memuat ulang halaman.',
    'hint' => 'Pembatasan ini aktif secara otomatis untuk menjaga kestabilan dan kenyamanan seluruh pengunjung.',
    'showReload' => true,
    'showBack' => false,
])
