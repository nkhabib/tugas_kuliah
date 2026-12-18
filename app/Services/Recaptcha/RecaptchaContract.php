<?php

namespace App\Services\Recaptcha;

use Illuminate\Container\Attributes\Bind;

#[Bind(RecaptchaServices::class)]
interface RecaptchaContract
{
    /**
     * Determine whether reCAPTCHA verification is enabled.
     */
    public function isEnabled(): bool;

    /**
     * Get the configured public reCAPTCHA site key.
     */
    public function siteKey(): string;

    /**
     * Verify a reCAPTCHA v2 response token with Google's verification API.
     */
    public function verify(?string $token, ?string $remoteIp = null): bool;
}
