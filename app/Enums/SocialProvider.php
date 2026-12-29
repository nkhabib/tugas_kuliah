<?php

namespace App\Enums;

enum SocialProvider: string
{
    case Google = 'google';
    case GitHub = 'github';
    case Facebook = 'facebook';
    case Instagram = 'instagram';

    /**
     * Get the human-readable provider label displayed in the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google (Gmail)',
            self::GitHub => 'GitHub',
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
        };
    }

    /**
     * Resolve the OAuth callback URL, preferring explicit env config and falling back to the callback route.
     */
    public function redirectUri(): string
    {
        $configured = trim((string) config("services.{$this->value}.redirect", ''));

        if ($configured !== '') {
            return $configured;
        }

        return route('member.social.callback', ['provider' => $this->value]);
    }

    /**
     * Determine whether OAuth credentials are configured for this provider.
     */
    public function isConfigured(): bool
    {
        $clientId = trim((string) config("services.{$this->value}.client_id", ''));
        $clientSecret = trim((string) config("services.{$this->value}.client_secret", ''));

        return $clientId !== '' && $clientSecret !== '' && $this->redirectUri() !== '';
    }

    /**
     * Return all supported provider string values.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $provider): string => $provider->value, self::cases());
    }
}
