{{ $brandName }} - Verifikasi Email Akun Member

Halo {{ $member->name }},

Terima kasih telah mendaftar di {{ $brandName }}. Untuk mengaktifkan penuh akun member Anda ({{ $member->email }}), silakan buka tautan verifikasi berikut:
{{ $verificationUrl }}

Catatan Keamanan:
- Tautan ini bertanda tangan digital dan hanya aktif selama {{ $expiresInMinutes }} menit.
- Jika Anda tidak merasa mendaftar akun di {{ $brandName }}, abaikan email ini.

Detail Permintaan:
- Waktu: {{ $requestedAt }}
@if ($requestedFromIp)
- Alamat IP: {{ $requestedFromIp }}
@endif
