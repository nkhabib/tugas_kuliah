<?php

namespace App\Support;

use Illuminate\Support\Str;
use Spatie\Activitylog\Contracts\Activity;

class ActivityLogSanitizer
{
    /**
     * Keys that must never be stored in activity log properties or attribute diffs.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'remember_token',
        'token',
        'reset_token',
        'access_token',
        'refresh_token',
        'id_token',
        'logout_token',
        'authorization_code',
        'code',
        'code_verifier',
        'secret',
        'secret_key',
        'client_secret',
        'api_key',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Sanitize sensitive keys and attach HTTP request metadata before an activity is saved.
     */
    public static function apply(Activity $activity): void
    {
        $properties = self::sanitizePayload($activity->properties?->toArray() ?? []);
        $changes = self::sanitizePayload($activity->attribute_changes?->toArray() ?? []);

        foreach (self::captureRequestContext() as $key => $value) {
            if (! array_key_exists($key, $properties) && $value !== null && $value !== '') {
                $properties[$key] = $value;
            }
        }

        $activity->properties = collect($properties);
        $activity->attribute_changes = collect($changes);
    }

    /**
     * Recursively remove sensitive keys from a metadata or attribute diff array.
     *
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    public static function sanitizePayload(array $payload): array
    {
        $sanitized = [];

        foreach ($payload as $key => $value) {
            if (is_string($key) && in_array(Str::lower($key), self::SENSITIVE_KEYS, true)) {
                continue;
            }

            $sanitized[$key] = is_array($value)
                ? self::sanitizePayload($value)
                : $value;
        }

        return $sanitized;
    }

    /**
     * Capture IP address and user agent when running inside an HTTP request context.
     *
     * @return array{ip_address: ?string, user_agent: ?string}
     */
    private static function captureRequestContext(): array
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return [
                'ip_address' => null,
                'user_agent' => null,
            ];
        }

        try {
            $request = request();

            if ($request === null) {
                return [
                    'ip_address' => null,
                    'user_agent' => null,
                ];
            }

            $userAgent = $request->userAgent();

            return [
                'ip_address' => $request->ip(),
                'user_agent' => is_string($userAgent) && $userAgent !== ''
                    ? Str::limit($userAgent, 500, '')
                    : null,
            ];
        } catch (\Throwable) {
            return [
                'ip_address' => null,
                'user_agent' => null,
            ];
        }
    }
}
