<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PasswordResetLimiter
{
    public const int COOLDOWN_SECONDS = 60;

    public const int DAILY_LIMIT = 5;

    /**
     * Check whether the email can currently request a password reset link.
     */
    public static function failureMessage(string $email): ?string
    {
        $remainingCooldown = self::remainingCooldownSeconds($email);

        if ($remainingCooldown > 0) {
            return "Silakan tunggu {$remainingCooldown} detik sebelum mengirim ulang email reset password.";
        }

        if (self::dailyCount($email) >= self::DAILY_LIMIT) {
            return 'Batas pengiriman email reset password hari ini (maksimal '.self::DAILY_LIMIT.' kali) sudah tercapai. Silakan coba lagi pada tanggal berikutnya.';
        }

        return null;
    }

    /**
     * Record a successful password reset email dispatch for cooldown and daily limit tracking.
     */
    public static function recordSend(string $email): void
    {
        $now = self::nowInAppTimezone();
        $cooldownUntil = $now->copy()->addSeconds(self::COOLDOWN_SECONDS)->timestamp;

        Cache::put(
            self::cooldownKey($email),
            $cooldownUntil,
            $now->copy()->addSeconds(self::COOLDOWN_SECONDS),
        );

        $dailyKey = self::dailyKey($email, $now);
        $endOfDay = $now->copy()->endOfDay()->addSecond();

        if (! Cache::has($dailyKey)) {
            Cache::put($dailyKey, 1, $endOfDay);

            return;
        }

        Cache::increment($dailyKey);
    }

    /**
     * Get the Unix timestamp when the 1-minute cooldown expires (0 if ready).
     */
    public static function cooldownUntil(string $email): int
    {
        $until = (int) Cache::get(self::cooldownKey($email), 0);

        return $until > self::nowInAppTimezone()->timestamp ? $until : 0;
    }

    /**
     * Get remaining cooldown seconds for the given email.
     */
    public static function remainingCooldownSeconds(string $email): int
    {
        $until = self::cooldownUntil($email);

        if ($until === 0) {
            return 0;
        }

        return max(0, $until - self::nowInAppTimezone()->timestamp);
    }

    /**
     * Get the number of reset password emails sent today for the given email.
     */
    public static function dailyCount(string $email): int
    {
        return (int) Cache::get(self::dailyKey($email, self::nowInAppTimezone()), 0);
    }

    /**
     * Determine whether the daily limit has been reached for the given email.
     */
    public static function hasReachedDailyLimit(string $email): bool
    {
        return self::dailyCount($email) >= self::DAILY_LIMIT;
    }

    private static function nowInAppTimezone(): Carbon
    {
        return now()->timezone((string) config('app.timezone', 'UTC'));
    }

    private static function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    private static function cooldownKey(string $email): string
    {
        return 'password_reset_cooldown:'.sha1(self::normalizeEmail($email));
    }

    private static function dailyKey(string $email, Carbon $now): string
    {
        return 'password_reset_daily:'.sha1(self::normalizeEmail($email)).':'.$now->format('Y-m-d');
    }
}
