@include('errors.layout', [
    'code' => 405,
    'variant' => 'warning',
    'icon' => 'ban',
    'title' => 'Metode Tidak Diizinkan',
    'message' => 'Permintaan tidak dapat diproses karena metode akses yang digunakan tidak didukung oleh halaman ini.',
    'hint' => 'Silakan kembali ke halaman sebelumnya atau buka kembali dari navigasi utama website.',
])
