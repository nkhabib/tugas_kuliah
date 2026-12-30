<?php

namespace App\Notifications;

use App\Models\Member;
use App\Services\SiteSetting\SiteSettingContract;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Throwable;

class MemberVerifyEmailNotification extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    /**
     * Maximum number of delivery attempts.
     */
    public int $tries = 3;

    /**
     * Seconds to wait before retrying a failed delivery.
     *
     * @var list<int>
     */
    public array $backoff = [10, 30, 60];

    /**
     * Maximum seconds the queued job may run before timing out.
     */
    public int $timeout = 30;

    /**
     * Delete the job if the notifiable member no longer exists.
     */
    public bool $deleteWhenMissingModels = true;

    public readonly string $requestedAt;

    public function __construct(
        public readonly ?string $requestedFromIp = null,
    ) {
        $this->requestedAt = now()->timezone((string) config('app.timezone', 'Asia/Jakarta'))->format('d M Y H:i T');
    }

    /**
     * Build the verification mail representation using HTML and plain-text templates.
     *
     * @param  Member  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $verificationUrl = $this->verificationUrl($notifiable);
        $expiresInMinutes = (int) config('auth.verification.expire', 60);
        $brandName = app(SiteSettingContract::class)->get()->site_name ?? 'Portal Editorial';

        return (new MailMessage)
            ->subject("Verifikasi Email Akun Member - {$brandName}")
            ->action('Verifikasi Email Saya', $verificationUrl)
            ->view(
                ['emails.member-verify-email', 'emails.member-verify-email-text'],
                [
                    'member' => $notifiable,
                    'brandName' => $brandName,
                    'verificationUrl' => $verificationUrl,
                    'expiresInMinutes' => $expiresInMinutes,
                    'requestedFromIp' => $this->requestedFromIp,
                    'requestedAt' => $this->requestedAt,
                ],
            );
    }

    /**
     * Build a temporary signed verification URL anchored to APP_URL for queued CLI workers.
     *
     * @param  Member  $notifiable
     */
    protected function verificationUrl($notifiable): string
    {
        $minutes = (int) config('auth.verification.expire', 60);
        $params = [
            'id' => $notifiable->getKey(),
            'hash' => sha1((string) $notifiable->getEmailForVerification()),
        ];

        $appUrl = rtrim((string) config('app.url'), '/');

        if ($appUrl === '') {
            return URL::temporarySignedRoute('member.verification.verify', now()->addMinutes($minutes), $params);
        }

        $scheme = parse_url($appUrl, PHP_URL_SCHEME);

        URL::forceRootUrl($appUrl);

        if (is_string($scheme) && $scheme !== '') {
            URL::forceScheme($scheme);
        }

        try {
            return URL::temporarySignedRoute('member.verification.verify', now()->addMinutes($minutes), $params);
        } finally {
            URL::forceRootUrl(null);
            URL::forceScheme(null);
        }
    }

    /**
     * Handle a terminal notification job failure without logging sensitive signed URLs.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('Failed to send member email verification notification.', [
            'requested_from_ip' => $this->requestedFromIp,
            'requested_at' => $this->requestedAt,
            'error' => $exception?->getMessage(),
        ]);
    }
}
