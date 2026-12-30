<?php

namespace App\Enums;

enum SocialProvider: string
{
    case Google = 'google';
    case GitHub = 'github';
    case Discord = 'discord';
    case LinkedIn = 'linkedin';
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
            self::Discord => 'Discord',
            self::LinkedIn => 'LinkedIn',
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
        };
    }

    /**
     * Get the underlying Socialite driver & services config key for this provider.
     */
    public function driverName(): string
    {
        return match ($this) {
            self::LinkedIn => 'linkedin-openid',
            default => $this->value,
        };
    }

    /**
     * Resolve the OAuth callback URL, preferring explicit env config and falling back to the callback route.
     */
    public function redirectUri(): string
    {
        $configured = trim((string) config("services.{$this->driverName()}.redirect", ''));

        if ($configured !== '') {
            return $configured;
        }

        return route('member.social.callback', ['provider' => $this->value]);
    }

    /**
     * Determine whether this provider is currently enabled in application config.
     */
    public function isEnabled(): bool
    {
        return (bool) config("services.{$this->driverName()}.enabled", false);
    }

    /**
     * Determine whether OAuth credentials are configured for this provider.
     */
    public function isConfigured(): bool
    {
        $clientId = trim((string) config("services.{$this->driverName()}.client_id", ''));
        $clientSecret = trim((string) config("services.{$this->driverName()}.client_secret", ''));

        return $clientId !== '' && $clientSecret !== '' && $this->redirectUri() !== '';
    }

    /**
     * Return all currently enabled social providers.
     *
     * @return list<self>
     */
    public static function enabledCases(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $provider): bool => $provider->isEnabled(),
        ));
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
