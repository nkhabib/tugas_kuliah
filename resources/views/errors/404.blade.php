@include('errors.layout', [
    'code' => 404,
    'variant' => 'info',
    'icon' => 'search',
    'title' => 'Halaman Tidak Ditemukan',
    'message' => 'Halaman atau artikel yang Anda cari tidak tersedia, mungkin telah dipindahkan, diubah alamatnya, atau sudah dihapus.',
    'hint' => 'Periksa kembali ejaan alamat URL atau kembali ke beranda untuk mencari berita dan artikel terbaru.',
])
