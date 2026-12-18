<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Permintaan Reset Password - Portal Editorial</title>
</head>
<body style="margin:0; padding:0; background-color:#e9eef5; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color:#0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#e9eef5; padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px; background-color:#f5f7fb; border:1px solid #cbd5e1; border-radius:12px; overflow:hidden;">
                    <tr>
                        <td style="background-color:#111827; padding:24px 28px; border-bottom:3px solid #4f46e5;">
                            <p style="margin:0; font-size:12px; font-weight:600; letter-spacing:0.08em; text-transform:uppercase; color:#a5b4fc;">
                                Portal Editorial &bull; Keamanan Akun
                            </p>
                            <h1 style="margin:6px 0 0; font-size:20px; font-weight:700; color:#f8fafc;">
                                Permintaan Reset Password
                            </h1>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:28px;">
                            <p style="margin:0 0 14px; font-size:15px; line-height:1.6; color:#0f172a;">
                                Halo, <strong>{{ $user->name }}</strong>
                                @if ($roleLabel)
                                    <span style="display:inline-block; margin-left:6px; padding:2px 8px; font-size:11px; font-weight:600; color:#4338ca; background-color:#e0e7ff; border-radius:999px;">
                                        {{ $roleLabel }}
                                    </span>
                                @endif
                            </p>

                            <p style="margin:0 0 18px; font-size:14px; line-height:1.65; color:#334155;">
                                Kami menerima permintaan untuk mengatur ulang password akun panel admin Anda (<strong>{{ $user->email }}</strong>). Klik tombol di bawah ini untuk membuat password baru:
                            </p>

                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0;">
                                <tr>
                                    <td align="center" style="border-radius:8px; background-color:#4f46e5;">
                                        <a href="{{ $resetUrl }}" target="_blank" rel="noopener noreferrer" style="display:inline-block; padding:12px 24px; font-size:14px; font-weight:600; color:#f8fafc; text-decoration:none; border-radius:8px;">
                                            Atur Ulang Password
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px; background-color:#eef2ff; border:1px solid #c7d2fe; border-radius:8px;">
                                <tr>
                                    <td style="padding:14px 16px; font-size:13px; line-height:1.6; color:#312e81;">
                                        <strong>Penting:</strong>
                                        <ul style="margin:6px 0 0; padding-left:18px;">
                                            <li>Tautan verifikasi ini hanya aktif selama <strong>{{ $expiresInMinutes }} menit</strong> dan hanya dapat dipakai <strong>1 kali</strong>.</li>
                                            <li>Setelah password berhasil diubah, <strong>semua sesi browser dan perangkat lain akan otomatis logout</strong>.</li>
                                        </ul>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 14px; font-size:13px; line-height:1.6; color:#475569;">
                                Jika Anda tidak mengajukan permintaan reset password ini, abaikan email ini. Password akun Anda tidak akan berubah.
                            </p>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0 0; background-color:#e9eef5; border:1px solid #cbd5e1; border-radius:8px;">
                                <tr>
                                    <td style="padding:12px 16px; font-size:12px; line-height:1.6; color:#475569;">
                                        <strong>Detail Permintaan:</strong><br>
                                        Waktu: {{ $requestedAt }}<br>
                                        @if ($requestedFromIp)
                                            Alamat IP: {{ $requestedFromIp }}<br>
                                        @endif
                                    </td>
                                </tr>
                            </table>

                            <hr style="border:none; border-top:1px solid #cbd5e1; margin:24px 0 16px;">

                            <p style="margin:0 0 6px; font-size:12px; color:#64748b;">
                                Jika tombol di atas tidak berfungsi, salin dan tempel tautan berikut ke browser Anda:
                            </p>
                            <p style="margin:0; font-size:12px; line-height:1.5; word-break:break-all; color:#4f46e5;">
                                <a href="{{ $resetUrl }}" style="color:#4f46e5; text-decoration:underline;">{{ $resetUrl }}</a>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:16px 28px; background-color:#e2e8f0; border-top:1px solid #cbd5e1; font-size:12px; color:#475569;">
                            Email ini dikirim otomatis oleh sistem keamanan <strong>Portal Editorial</strong>. Mohon tidak membalas email ini.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
