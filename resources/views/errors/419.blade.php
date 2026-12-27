@include('errors.layout', [
    'code' => 419,
    'variant' => 'warning',
    'icon' => 'clock',
    'title' => 'Sesi Telah Kedaluwarsa',
    'message' => 'Halaman ini sudah terlalu lama tidak aktif sehingga token keamanan tidak lagi valid.',
    'hint' => 'Klik tombol Muat Ulang untuk menyegarkan halaman dan melanjutkan aktivitas Anda dengan aman.',
    'showReload' => true,
    'showBack' => false,
])
