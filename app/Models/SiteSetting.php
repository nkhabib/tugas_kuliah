<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable([
    'site_name',
    'tagline',
    'description',
    'logo_path',
    'logo_dark_path',
    'icon_path',
    'contact_email',
    'contact_phone',
    'whatsapp_number',
    'operational_hours',
    'address',
    'maps_url',
    'footer_text',
    'copyright_text',
    'social_facebook',
    'social_instagram',
    'social_x',
    'social_youtube',
    'social_tiktok',
    'social_linkedin',
    'meta_title',
    'meta_description',
    'meta_keywords',
])]
class SiteSetting extends Model
{
    use LogsActivity;

    public const CACHE_KEY = 'site_settings.current';

    public const STORAGE_DISK = 'local';

    /**
     * Register model lifecycle hooks to keep cached settings fresh.
     */
    protected static function booted(): void
    {
        static::saved(static function (): void {
            Cache::forget(self::CACHE_KEY);
        });

        static::deleted(static function (): void {
            Cache::forget(self::CACHE_KEY);
        });
    }

    /**
     * Configure automatic Spatie activity logging for website configuration changes.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('settings')
            ->logOnly([
                'site_name',
                'tagline',
                'description',
                'logo_path',
                'logo_dark_path',
                'icon_path',
                'contact_email',
                'contact_phone',
                'whatsapp_number',
                'operational_hours',
                'address',
                'maps_url',
                'footer_text',
                'copyright_text',
                'social_facebook',
                'social_instagram',
                'social_x',
                'social_youtube',
                'social_tiktok',
                'social_linkedin',
                'meta_title',
                'meta_description',
                'meta_keywords',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $eventName): string => match ($eventName) {
                'created' => 'Initialized website settings.',
                'updated' => 'Updated website settings.',
                'deleted' => 'Deleted website settings.',
                default => "Website settings {$eventName}.",
            });
    }

    /**
     * Default values used when no settings record exists yet.
     *
     * @return array<string, string|null>
     */
    public static function defaults(): array
    {
        return [
            'site_name' => 'Portal Editorial',
            'tagline' => 'Berita, Artikel & Informasi Terpercaya',
            'description' => 'Website portal berita dan artikel yang menyajikan informasi aktual serta bacaan bermanfaat.',
            'logo_path' => null,
            'logo_dark_path' => null,
            'icon_path' => null,
            'contact_email' => 'nur.m.khabib@outlook.com',
            'contact_phone' => null,
            'whatsapp_number' => null,
            'operational_hours' => null,
            'address' => null,
            'maps_url' => null,
            'footer_text' => 'Website ini masih dalam tahap pengembangan dan penyempurnaan. Konten serta fitur lengkap akan segera tersedia.',
            'copyright_text' => '© {year} Portal Editorial. Hak cipta dilindungi.',
            'social_facebook' => null,
            'social_instagram' => null,
            'social_x' => null,
            'social_youtube' => null,
            'social_tiktok' => null,
            'social_linkedin' => null,
            'meta_title' => 'Portal Editorial - Berita, Artikel & Informasi Terpercaya',
            'meta_description' => 'Portal berita dan artikel yang sedang dalam tahap pengembangan.',
            'meta_keywords' => 'berita, artikel, portal editorial, informasi',
        ];
    }

    /**
     * Build a public route URL for the main logo if present.
     */
    public function logoUrl(): ?string
    {
        return $this->assetRouteUrl('logo', $this->logo_path);
    }

    /**
     * Build a public route URL for the dark-mode logo if present.
     */
    public function logoDarkUrl(): ?string
    {
        return $this->assetRouteUrl('logo_dark', $this->logo_dark_path);
    }

    /**
     * Build a public route URL for the site icon / favicon if present.
     */
    public function iconUrl(): ?string
    {
        return $this->assetRouteUrl('icon', $this->icon_path);
    }

    /**
     * Generate short initials fallback when no logo image is uploaded.
     */
    public function initials(): string
    {
        $words = preg_split('/\s+/', trim((string) $this->site_name)) ?: [];
        $initials = collect($words)
            ->filter(fn (string $word): bool => $word !== '')
            ->take(2)
            ->map(fn (string $word): string => Str::upper(Str::substr($word, 0, 1)))
            ->implode('');

        return $initials !== '' ? $initials : 'PE';
    }

    /**
     * Return copyright text with {year} replaced by the current year.
     */
    public function resolvedCopyright(): string
    {
        $template = trim((string) ($this->copyright_text ?? ''));

        if ($template === '') {
            return '© '.now()->year.' '.$this->site_name.'.';
        }

        return str_replace('{year}', (string) now()->year, $template);
    }

    /**
     * Return only validated http/https social links keyed by platform label.
     *
     * @return list<array{key: string, label: string, url: string}>
     */
    public function socialLinks(): array
    {
        $platforms = [
            ['key' => 'facebook', 'label' => 'Facebook', 'value' => $this->social_facebook],
            ['key' => 'instagram', 'label' => 'Instagram', 'value' => $this->social_instagram],
            ['key' => 'x', 'label' => 'X (Twitter)', 'value' => $this->social_x],
            ['key' => 'youtube', 'label' => 'YouTube', 'value' => $this->social_youtube],
            ['key' => 'tiktok', 'label' => 'TikTok', 'value' => $this->social_tiktok],
            ['key' => 'linkedin', 'label' => 'LinkedIn', 'value' => $this->social_linkedin],
        ];

        $links = [];

        foreach ($platforms as $platform) {
            $safeUrl = self::sanitizeExternalUrl($platform['value']);

            if ($safeUrl !== null) {
                $links[] = [
                    'key' => $platform['key'],
                    'label' => $platform['label'],
                    'url' => $safeUrl,
                ];
            }
        }

        return $links;
    }

    /**
     * Sanitize external URLs so only http:// or https:// links are rendered.
     */
    public static function sanitizeExternalUrl(?string $url): ?string
    {
        $trimmed = trim((string) ($url ?? ''));

        if ($trimmed === '') {
            return null;
        }

        $scheme = Str::lower((string) parse_url($trimmed, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return filter_var($trimmed, FILTER_VALIDATE_URL) !== false ? $trimmed : null;
    }

    /**
     * Return a safe WhatsApp chat URL built from digits in whatsapp_number.
     */
    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) ($this->whatsapp_number ?? '')) ?? '';

        if ($digits === '') {
            return null;
        }

        if (Str::startsWith($digits, '0')) {
            $digits = '62'.Str::substr($digits, 1);
        }

        return 'https://wa.me/'.$digits;
    }

    /**
     * Return a clean, structured array suitable for public views and future API responses.
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'branding' => [
                'site_name' => $this->site_name,
                'tagline' => $this->tagline,
                'description' => $this->description,
                'logo_url' => $this->logoUrl(),
                'logo_dark_url' => $this->logoDarkUrl(),
                'icon_url' => $this->iconUrl(),
            ],
            'contact' => [
                'email' => $this->contact_email,
                'phone' => $this->contact_phone,
                'whatsapp_number' => $this->whatsapp_number,
                'whatsapp_url' => $this->whatsappUrl(),
                'operational_hours' => $this->operational_hours,
                'address' => $this->address,
                'maps_url' => self::sanitizeExternalUrl($this->maps_url),
            ],
            'footer' => [
                'text' => $this->footer_text,
                'copyright' => $this->resolvedCopyright(),
            ],
            'social' => $this->socialLinks(),
            'seo' => [
                'meta_title' => $this->meta_title ?: $this->site_name,
                'meta_description' => $this->meta_description ?: $this->description,
                'meta_keywords' => $this->meta_keywords,
            ],
        ];
    }

    /**
     * Build a versioned route URL served from private storage without requiring storage:link.
     */
    private function assetRouteUrl(string $assetKey, ?string $path): ?string
    {
        $trimmed = trim((string) ($path ?? ''));

        if ($trimmed === '') {
            return null;
        }

        return route('site-assets.show', [
            'asset' => $assetKey,
            'v' => substr(sha1($trimmed), 0, 10),
        ]);
    }
}
