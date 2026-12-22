<?php

namespace App\Services\SiteSetting;

use App\Models\SiteSetting;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Http\UploadedFile;

#[Bind(SiteSettingServices::class)]
interface SiteSettingContract
{
    /**
     * Retrieve the active website settings (cached, with safe defaults fallback).
     */
    public function get(): SiteSetting;

    /**
     * Retrieve a clean, structured array of website settings for public views and API responses.
     *
     * @return array<string, mixed>
     */
    public function getPublicData(): array;

    /**
     * Persist updated website settings and optional branding file uploads.
     *
     * @param  array<string, mixed>  $data
     * @param  array{logo?: UploadedFile|null, logo_dark?: UploadedFile|null, icon?: UploadedFile|null}  $uploads
     */
    public function update(array $data, array $uploads = []): SiteSetting;

    /**
     * Remove a stored branding asset ('logo', 'logo_dark', or 'icon').
     */
    public function removeAsset(string $asset): SiteSetting;

    /**
     * Resolve a stored branding asset file from private storage for HTTP delivery.
     *
     * @return array{path: string, mime: string, last_modified: int, etag: string}|null
     */
    public function resolveAsset(string $asset): ?array;

    /**
     * Invalidate cached website settings.
     */
    public function clearCache(): void;
}
