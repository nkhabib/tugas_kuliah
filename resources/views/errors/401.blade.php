@include('errors.layout', [
    'code' => 401,
    'variant' => 'info',
    'icon' => 'lock',
    'title' => 'Autentikasi Diperlukan',
    'message' => 'Anda perlu masuk ke akun terlebih dahulu untuk mengakses halaman atau sumber daya ini.',
    'hint' => 'Jika Anda adalah anggota tim redaksi, silakan masuk melalui halaman login panel.',
    'primaryLabel' => 'Kembali ke Beranda',
])
