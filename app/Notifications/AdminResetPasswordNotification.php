<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Throwable;

class AdminResetPasswordNotification extends ResetPassword implements ShouldQueue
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
     * Delete the job if the notifiable user no longer exists.
     */
    public bool $deleteWhenMissingModels = true;

    public readonly string $requestedAt;

    /**
     * Create a notification instance.
     */
    public function __construct(
        #[SensitiveParameter] string $token,
        public readonly ?string $requestedFromIp = null,
    ) {
        parent::__construct($token);
        $this->requestedAt = now()->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d M Y H:i T');
    }

    /**
     * Build the mail representation of the notification.
     *
     * @param  User  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        if (static::$toMailCallback) {
            return call_user_func(static::$toMailCallback, $notifiable, $this->token);
        }

        $url = $this->resetUrl($notifiable);
        $expiresInMinutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 15);

        return (new MailMessage)
            ->subject('Permintaan Reset Password Akun Admin - Portal Editorial')
            ->action('Atur Ulang Password', $url)
            ->view(
                ['emails.admin-reset-password', 'emails.admin-reset-password-text'],
                [
                    'user' => $notifiable,
                    'roleLabel' => method_exists($notifiable, 'roleLabel') ? $notifiable->roleLabel() : null,
                    'resetUrl' => $url,
                    'expiresInMinutes' => $expiresInMinutes,
                    'requestedFromIp' => $this->requestedFromIp,
                    'requestedAt' => $this->requestedAt,
                ],
            );
    }

    /**
     * Handle a terminal notification job failure without logging sensitive tokens.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('Failed to send admin password reset email.', [
            'requested_from_ip' => $this->requestedFromIp,
            'requested_at' => $this->requestedAt,
            'error' => $exception?->getMessage(),
        ]);
    }
}
