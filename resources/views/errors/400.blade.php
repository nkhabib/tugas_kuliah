@include('errors.layout', [
    'code' => 400,
    'variant' => 'warning',
    'icon' => 'alert',
    'title' => 'Permintaan Tidak Valid',
    'message' => 'Server tidak dapat memahami permintaan yang dikirim karena format data tidak sesuai atau tidak lengkap.',
    'hint' => 'Periksa kembali tautan atau data yang Anda kirimkan, lalu coba ulangi kembali.',
    'showReload' => true,
])
