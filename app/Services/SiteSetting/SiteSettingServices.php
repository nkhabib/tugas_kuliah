<?php

namespace App\Services\SiteSetting;

use App\Models\SiteSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class SiteSettingServices implements SiteSettingContract
{
    private const ASSET_COLUMNS = [
        'logo' => 'logo_path',
        'logo_dark' => 'logo_dark_path',
        'icon' => 'icon_path',
    ];

    private const TEXT_COLUMNS = [
        'tagline',
        'description',
        'contact_email',
        'contact_phone',
        'whatsapp_number',
        'operational_hours',
        'address',
        'footer_text',
        'copyright_text',
        'meta_title',
        'meta_description',
        'meta_keywords',
    ];

    private const URL_COLUMNS = [
        'maps_url',
        'social_facebook',
        'social_instagram',
        'social_x',
        'social_youtube',
        'social_tiktok',
        'social_linkedin',
    ];

    /**
     * {@inheritDoc}
     */
    public function get(): SiteSetting
    {
        $attributes = Cache::rememberForever(SiteSetting::CACHE_KEY, function (): array {
            if (! Schema::hasTable('site_settings')) {
                return SiteSetting::defaults();
            }

            $record = SiteSetting::query()->first();

            if ($record === null) {
                return SiteSetting::defaults();
            }

            return array_merge(SiteSetting::defaults(), $record->attributesToArray());
        });

        $setting = new SiteSetting;
        $setting->forceFill($attributes);

        if (isset($attributes['id']) && $attributes['id'] !== null) {
            $setting->exists = true;
            $setting->syncOriginal();
        }

        return $setting;
    }

    /**
     * {@inheritDoc}
     */
    public function getPublicData(): array
    {
        return $this->get()->toPublicArray();
    }

    /**
     * {@inheritDoc}
     */
    public function update(array $data, array $uploads = []): SiteSetting
    {
        $normalized = $this->normalizeAttributes($data);
        $newlyUploadedPaths = [];
        $pathsToDelete = [];

        try {
            $setting = DB::transaction(function () use ($normalized, $uploads, &$newlyUploadedPaths, &$pathsToDelete): SiteSetting {
                $record = $this->ensureRecord();
                $record->fill($normalized);

                foreach (self::ASSET_COLUMNS as $key => $column) {
                    $file = $uploads[$key] ?? null;

                    if (! $file instanceof UploadedFile) {
                        continue;
                    }

                    $oldPath = $record->{$column};
                    $extension = $this->resolveSafeExtension($file, $key);
                    $filename = $key.'-'.Str::uuid().'.'.$extension;
                    $storedPath = $file->storeAs('settings', $filename, SiteSetting::STORAGE_DISK);

                    if ($storedPath === false) {
                        throw new InvalidArgumentException("Gagal menyimpan berkas {$key}.");
                    }

                    $newlyUploadedPaths[] = $storedPath;
                    $record->{$column} = $storedPath;

                    if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $storedPath) {
                        $pathsToDelete[] = $oldPath;
                    }
                }

                $record->save();

                return $record->refresh();
            });
        } catch (Throwable $exception) {
            $this->deleteStoredFiles($newlyUploadedPaths);

            throw $exception;
        }

        $this->deleteStoredFiles($pathsToDelete);
        $this->clearCache();

        return $setting;
    }

    /**
     * {@inheritDoc}
     */
    public function removeAsset(string $asset): SiteSetting
    {
        $column = self::ASSET_COLUMNS[$asset] ?? null;

        if ($column === null) {
            throw new InvalidArgumentException('Jenis aset tidak dikenali.');
        }

        $oldPath = null;

        $setting = DB::transaction(function () use ($column, &$oldPath): SiteSetting {
            $record = $this->ensureRecord();
            $currentPath = $record->{$column};

            if (is_string($currentPath) && $currentPath !== '') {
                $oldPath = $currentPath;
                $record->{$column} = null;
                $record->save();
            }

            return $record->refresh();
        });

        if ($oldPath !== null) {
            $this->deleteStoredFiles([$oldPath]);
        }

        $this->clearCache();

        return $setting;
    }

    /**
     * {@inheritDoc}
     */
    public function resolveAsset(string $asset): ?array
    {
        $column = self::ASSET_COLUMNS[$asset] ?? null;

        if ($column === null) {
            return null;
        }

        $relativePath = trim((string) ($this->get()->{$column} ?? ''));

        if ($relativePath === '' || ! str_starts_with($relativePath, 'settings/') || str_contains($relativePath, '..')) {
            return null;
        }

        $disk = Storage::disk(SiteSetting::STORAGE_DISK);

        if (! $disk->exists($relativePath)) {
            return null;
        }

        $extension = Str::lower(pathinfo($relativePath, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'ico' => 'image/x-icon',
            default => (string) ($disk->mimeType($relativePath) ?: 'application/octet-stream'),
        };

        $lastModified = (int) $disk->lastModified($relativePath);

        return [
            'path' => $disk->path($relativePath),
            'mime' => $mime,
            'last_modified' => $lastModified,
            'etag' => sha1($relativePath.'|'.$lastModified),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function clearCache(): void
    {
        Cache::forget(SiteSetting::CACHE_KEY);
    }

    /**
     * Ensure a persisted settings row exists inside the current transaction.
     */
    private function ensureRecord(): SiteSetting
    {
        $record = SiteSetting::query()->lockForUpdate()->first();

        if ($record !== null) {
            return $record;
        }

        return SiteSetting::query()->create(SiteSetting::defaults());
    }

    /**
     * Normalize form attributes and validate essential invariants.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private function normalizeAttributes(array $data): array
    {
        $siteName = trim((string) ($data['site_name'] ?? ''));

        if ($siteName === '') {
            throw new InvalidArgumentException('Nama website wajib diisi.');
        }

        $attributes = [
            'site_name' => $siteName,
        ];

        foreach (self::TEXT_COLUMNS as $column) {
            if (! array_key_exists($column, $data)) {
                continue;
            }

            $value = trim((string) ($data[$column] ?? ''));
            $attributes[$column] = $value !== '' ? $value : null;
        }

        foreach (self::URL_COLUMNS as $column) {
            if (! array_key_exists($column, $data)) {
                continue;
            }

            $raw = trim((string) ($data[$column] ?? ''));

            if ($raw === '') {
                $attributes[$column] = null;

                continue;
            }

            $sanitized = SiteSetting::sanitizeExternalUrl($raw);

            if ($sanitized === null) {
                throw new InvalidArgumentException('Tautan URL harus diawali dengan http:// atau https:// dan valid.');
            }

            $attributes[$column] = $sanitized;
        }

        return $attributes;
    }

    /**
     * Resolve an allow-listed safe file extension for uploaded branding assets.
     */
    private function resolveSafeExtension(UploadedFile $file, string $assetKey): string
    {
        $allowed = $assetKey === 'icon'
            ? ['png', 'ico', 'webp', 'jpg', 'jpeg']
            : ['png', 'jpg', 'jpeg', 'webp'];

        $guessed = Str::lower((string) ($file->guessExtension() ?: ''));

        if ($guessed === 'jpeg') {
            return 'jpg';
        }

        if (in_array($guessed, $allowed, true)) {
            return $guessed;
        }

        $clientExt = Str::lower($file->getClientOriginalExtension());

        if (in_array($clientExt, $allowed, true)) {
            return $clientExt === 'jpeg' ? 'jpg' : $clientExt;
        }

        throw new InvalidArgumentException("Format berkas {$assetKey} tidak didukung.");
    }

    /**
     * Safely delete obsolete files from private storage (and clean legacy public copies if any).
     *
     * @param  list<string>  $paths
     */
    private function deleteStoredFiles(array $paths): void
    {
        $privateDisk = Storage::disk(SiteSetting::STORAGE_DISK);
        $publicDisk = Storage::disk('public');

        foreach (array_unique($paths) as $path) {
            if ($path === '') {
                continue;
            }

            if ($privateDisk->exists($path)) {
                $privateDisk->delete($path);
            }

            if ($publicDisk->exists($path)) {
                $publicDisk->delete($path);
            }
        }
    }
}
