<?php

namespace App\Services\Recaptcha;

use Illuminate\Support\Facades\Http;
use Throwable;

class RecaptchaServices implements RecaptchaContract
{
    /**
     * {@inheritDoc}
     */
    public function isEnabled(): bool
    {
        return (bool) config('services.recaptcha.enabled', false);
    }

    /**
     * {@inheritDoc}
     */
    public function siteKey(): string
    {
        return (string) config('services.recaptcha.site_key', '');
    }

    /**
     * {@inheritDoc}
     */
    public function verify(?string $token, ?string $remoteIp = null): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        $secretKey = (string) config('services.recaptcha.secret_key', '');
        $trimmedToken = trim((string) $token);

        if ($secretKey === '' || $trimmedToken === '') {
            return false;
        }

        $payload = [
            'secret' => $secretKey,
            'response' => $trimmedToken,
        ];

        if ($remoteIp !== null && $remoteIp !== '') {
            $payload['remoteip'] = $remoteIp;
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(3)
                ->timeout(5)
                ->post((string) config('services.recaptcha.verify_url'), $payload);
        } catch (Throwable) {
            return false;
        }

        if (! $response->successful()) {
            return false;
        }

        $body = $response->json();

        return is_array($body) && ($body['success'] ?? false) === true;
    }
}
