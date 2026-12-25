<?php

namespace App\Models;

use App\Enums\AdPlacement;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable([
    'placement',
    'title',
    'description',
    'sponsor_name',
    'badge_label',
    'size_hint',
    'banner_path',
    'alt_text',
    'link_url',
    'cta_text',
    'open_in_new_tab',
    'is_sponsored',
    'show_label',
    'is_active',
    'priority',
    'starts_at',
    'ends_at',
    'clicks_count',
])]
class Advertisement extends Model
{
    use HasFactory, LogsActivity;

    public const CACHE_KEY = 'advertisements.active_records';

    public const STORAGE_DISK = 'local';

    public const STORAGE_DIRECTORY = 'advertisements';

    public const BANNER_FILENAME_PATTERN = '/^ad-[0-9a-f\-]+\.(png|jpg|jpeg|webp)$/i';

    /**
     * Keep cached active advertisement slots synchronized on write operations.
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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'placement' => AdPlacement::class,
            'open_in_new_tab' => 'boolean',
            'is_sponsored' => 'boolean',
            'show_label' => 'boolean',
            'is_active' => 'boolean',
            'priority' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'clicks_count' => 'integer',
        ];
    }

    /**
     * Configure automatic Spatie activity logging for advertisement changes.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('advertisements')
            ->logOnly([
                'placement',
                'title',
                'description',
                'sponsor_name',
                'badge_label',
                'size_hint',
                'banner_path',
                'alt_text',
                'link_url',
                'cta_text',
                'open_in_new_tab',
                'is_sponsored',
                'show_label',
                'is_active',
                'priority',
                'starts_at',
                'ends_at',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $eventName): string => match ($eventName) {
                'created' => 'Created advertisement ":subject.title".',
                'updated' => 'Updated advertisement ":subject.title".',
                'deleted' => 'Deleted advertisement ":subject.title".',
                default => "Advertisement \":subject.title\" {$eventName}.",
            });
    }

    /**
     * Determine whether this ad is currently eligible to display on the public homepage.
     */
    public function isCurrentlyLive(?Carbon $at = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $now = $at ?? now();

        if ($this->starts_at !== null && $this->starts_at->greaterThan($now)) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->lessThan($now)) {
            return false;
        }

        return true;
    }

    /**
     * Return a human-readable Indonesian schedule state key.
     *
     * @return 'inactive'|'scheduled'|'expired'|'live'
     */
    public function scheduleState(?Carbon $at = null): string
    {
        if (! $this->is_active) {
            return 'inactive';
        }

        $now = $at ?? now();

        if ($this->starts_at !== null && $this->starts_at->greaterThan($now)) {
            return 'scheduled';
        }

        if ($this->ends_at !== null && $this->ends_at->lessThan($now)) {
            return 'expired';
        }

        return 'live';
    }

    /**
     * Check whether a banner image file path is configured.
     */
    public function hasBanner(): bool
    {
        return is_string($this->banner_path) && trim($this->banner_path) !== '';
    }

    /**
     * Return the versioned public URL for the uploaded banner image, if any.
     */
    public function bannerUrl(): ?string
    {
        if (! $this->hasBanner() || ! $this->exists) {
            return null;
        }

        return route('ads.banner', [
            'advertisement' => $this->id,
            'v' => substr(sha1((string) $this->banner_path), 0, 10),
        ]);
    }

    /**
     * Return the sanitized external destination URL (http/https only), if configured.
     */
    public function safeLinkUrl(): ?string
    {
        return SiteSetting::sanitizeExternalUrl($this->link_url);
    }

    /**
     * Return the tracked public click redirect URL when a safe destination link exists.
     */
    public function clickUrl(): ?string
    {
        if ($this->safeLinkUrl() === null || ! $this->exists) {
            return null;
        }

        return route('ads.click', ['advertisement' => $this->id]);
    }

    /**
     * Build the HTML rel attribute string for the advertisement anchor tag.
     */
    public function linkRelAttribute(): string
    {
        $rels = ['noopener', 'noreferrer', 'nofollow'];

        if ($this->is_sponsored) {
            $rels[] = 'sponsored';
        }

        return implode(' ', $rels);
    }

    /**
     * Return the resolved badge label text shown on the public slot when enabled.
     */
    public function resolvedBadgeLabel(): string
    {
        $label = trim((string) ($this->badge_label ?? ''));

        return $label !== '' ? $label : 'Iklan';
    }

    /**
     * Return the resolved alt text for the banner image.
     */
    public function resolvedAltText(): string
    {
        $alt = trim((string) ($this->alt_text ?? ''));

        if ($alt !== '') {
            return $alt;
        }

        $sponsor = trim((string) ($this->sponsor_name ?? ''));

        return $sponsor !== '' ? "{$this->title} — {$sponsor}" : $this->title;
    }

    /**
     * Return the resolved dimension hint for placeholder rendering.
     */
    public function resolvedSizeHint(): ?string
    {
        $hint = trim((string) ($this->size_hint ?? ''));

        if ($hint !== '') {
            return $hint;
        }

        return $this->placement?->defaultSizeHint();
    }
}
