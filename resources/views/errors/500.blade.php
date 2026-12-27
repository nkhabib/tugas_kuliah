@include('errors.layout', [
    'code' => 500,
    'variant' => 'danger',
    'icon' => 'server',
    'title' => 'Terjadi Kesalahan Server',
    'message' => 'Maaf, terjadi kendala internal pada server kami saat memproses permintaan Anda.',
    'hint' => 'Tim teknis telah mencatat kejadian ini. Silakan coba muat ulang beberapa saat lagi.',
    'showReload' => true,
])
