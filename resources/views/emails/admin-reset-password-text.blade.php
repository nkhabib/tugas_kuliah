Portal Editorial - Permintaan Reset Password Akun Admin

Halo {{ $user->name }}@if ($roleLabel) ({{ $roleLabel }})@endif,

Kami menerima permintaan untuk mengatur ulang password akun panel admin Anda ({{ $user->email }}).

Gunakan tautan berikut untuk mengatur ulang password Anda:
{{ $resetUrl }}

Catatan Keamanan:
- Tautan ini hanya aktif selama {{ $expiresInMinutes }} menit dan hanya dapat digunakan satu kali.
- Setelah password diperbarui, semua sesi browser dan perangkat yang sedang login akan otomatis logout.
- Jika Anda tidak meminta reset password, abaikan email ini.

Detail Permintaan:
- Waktu: {{ $requestedAt }}
@if ($requestedFromIp)
- Alamat IP: {{ $requestedFromIp }}
@endif
