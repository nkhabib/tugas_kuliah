@include('errors.layout', [
    'code' => 403,
    'variant' => 'danger',
    'icon' => 'shield',
    'title' => 'Akses Ditolak',
    'message' => 'Maaf, akun Anda tidak memiliki izin yang cukup untuk membuka halaman atau melakukan tindakan ini.',
    'hint' => 'Jika Anda memerlukan akses tambahan, silakan hubungi Administrator.',
])
