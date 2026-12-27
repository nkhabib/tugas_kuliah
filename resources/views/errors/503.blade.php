@include('errors.layout', [
    'code' => 503,
    'variant' => 'info',
    'icon' => 'wrench',
    'title' => 'Sedang Dalam Pemeliharaan',
    'message' => 'Website saat ini sedang menjalani pembaruan atau pemeliharaan terjadwal demi peningkatan kualitas layanan.',
    'hint' => 'Kami akan segera kembali online. Silakan coba muat ulang halaman dalam beberapa menit.',
    'showReload' => true,
    'showBack' => false,
])
