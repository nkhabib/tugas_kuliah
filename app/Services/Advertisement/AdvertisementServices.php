<?php

namespace App\Services\Advertisement;

use App\Enums\AdPlacement;
use App\Models\Advertisement;
use App\Models\SiteSetting;
use App\Support\SafeBannerUploader;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

class AdvertisementServices implements AdvertisementContract
{
    public const TOP_ROTATION_LIMIT = 3;

    public function __construct(
        private readonly SafeBannerUploader $uploader,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Advertisement::query();

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';

            $query->where(function (Builder $subQuery) use ($pattern): void {
                $subQuery
                    ->where('title', 'like', $pattern)
                    ->orWhere('sponsor_name', 'like', $pattern)
                    ->orWhere('description', 'like', $pattern)
                    ->orWhere('link_url', 'like', $pattern);
            });
        }

        $placement = trim((string) ($filters['placement'] ?? ''));

        if ($placement !== '' && in_array($placement, AdPlacement::values(), true)) {
            $query->where('placement', $placement);
        }

        $status = trim((string) ($filters['status'] ?? ''));
        $now = now();

        if ($status === 'live') {
            $query->where('is_active', true)
                ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
        } elseif ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        } elseif ($status === 'scheduled') {
            $query->where('is_active', true)->whereNotNull('starts_at')->where('starts_at', '>', $now);
        } elseif ($status === 'expired') {
            $query->where('is_active', true)->whereNotNull('ends_at')->where('ends_at', '<', $now);
        }

        $sortBy = trim((string) ($filters['sort_by'] ?? ''));
        $sortDir = strtolower(trim((string) ($filters['sort_dir'] ?? '')));

        $this->applySorting($query, $sortBy, $sortDir);

        return $query->paginate(max(5, min(100, $perPage)));
    }

    /**
     * {@inheritDoc}
     */
    public function getOverviewStats(): array
    {
        $activeSlots = $this->getActiveSlotsForHomepage();
        $liveSlotsCount = count(array_filter($activeSlots, static fn (?Advertisement $ad): bool => $ad !== null));

        return [
            'total_count' => Advertisement::query()->count(),
            'live_slots_count' => $liveSlotsCount,
            'inactive_count' => Advertisement::query()->where('is_active', false)->count(),
            'with_banner_count' => Advertisement::query()->whereNotNull('banner_path')->where('banner_path', '!=', '')->count(),
            'total_clicks' => (int) Advertisement::query()->sum('clicks_count'),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getActiveSlotsForHomepage(): array
    {
        $slots = [];
        $candidates = [];

        foreach (AdPlacement::cases() as $placement) {
            $slots[$placement->value] = null;
            $candidates[$placement->value] = [];
        }

        $rows = Cache::remember(Advertisement::CACHE_KEY, now()->addMinutes(30), function (): array {
            if (! Schema::hasTable('advertisements')) {
                return [];
            }

            return Advertisement::query()
                ->where('is_active', true)
                ->orderByDesc('priority')
                ->orderByDesc('id')
                ->get()
                ->map(static fn (Advertisement $ad): array => $ad->getAttributes())
                ->all();
        });

        $now = now();

        foreach ($rows as $attributes) {
            $placementKey = (string) ($attributes['placement'] ?? '');

            if (
                ! array_key_exists($placementKey, $candidates)
                || count($candidates[$placementKey]) >= self::TOP_ROTATION_LIMIT
            ) {
                continue;
            }

            $ad = new Advertisement;
            $ad->forceFill($attributes);
            $ad->exists = isset($attributes['id']) && $attributes['id'] !== null;
            $ad->syncOriginal();

            if ($ad->isCurrentlyLive($now)) {
                $candidates[$placementKey][] = $ad;
            }
        }

        foreach ($candidates as $placementKey => $topAds) {
            if ($topAds === []) {
                continue;
            }

            $slots[$placementKey] = $topAds[random_int(0, count($topAds) - 1)];
        }

        return $slots;
    }

    /**
     * {@inheritDoc}
     */
    public function getPlacementSummary(): array
    {
        $allAds = Advertisement::query()
            ->orderByDesc('is_active')
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->get();

        $grouped = $allAds->groupBy(static fn (Advertisement $ad): string => $ad->placement->value);
        $now = now();
        $summary = [];

        foreach (AdPlacement::cases() as $placement) {
            $group = $grouped->get($placement->value) ?? collect();
            $liveGroup = $group->filter(static fn (Advertisement $ad): bool => $ad->isCurrentlyLive($now))->values();

            $summary[$placement->value] = [
                'placement' => $placement,
                'active_ad' => $liveGroup->first(),
                'existing_ad' => $group->first(),
                'total_count' => $group->count(),
                'live_count' => $liveGroup->count(),
            ];
        }

        return $summary;
    }

    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?Advertisement
    {
        return Advertisement::query()->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function findByPlacement(string $placement): ?Advertisement
    {
        if (! in_array($placement, AdPlacement::values(), true)) {
            return null;
        }

        return Advertisement::query()
            ->where('placement', $placement)
            ->orderByDesc('is_active')
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data, ?UploadedFile $banner = null): Advertisement
    {
        $attributes = $this->normalizeAttributes($data);
        $placement = AdPlacement::from($attributes['placement']);
        $storedPath = null;

        if ($banner instanceof UploadedFile) {
            $stored = $this->uploader->store(
                file: $banner,
                disk: Advertisement::STORAGE_DISK,
                directory: Advertisement::STORAGE_DIRECTORY,
                prefix: 'ad',
                placement: $placement,
            );
            $storedPath = $stored['path'];
            $attributes['banner_path'] = $storedPath;
        }

        try {
            $ad = DB::transaction(static fn (): Advertisement => Advertisement::query()->create($attributes));
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                $this->deleteStoredFiles([$storedPath]);
            }

            throw $exception;
        }

        $this->clearCache();

        return $ad;
    }

    /**
     * {@inheritDoc}
     */
    public function update(Advertisement $advertisement, array $data, ?UploadedFile $banner = null, bool $removeBanner = false): Advertisement
    {
        $attributes = $this->normalizeAttributes($data);
        $targetPlacement = AdPlacement::from($attributes['placement']);
        $newlyStoredPath = null;
        $pathsToDelete = [];
        $oldPath = $advertisement->banner_path;

        if ($banner instanceof UploadedFile) {
            $stored = $this->uploader->store(
                file: $banner,
                disk: Advertisement::STORAGE_DISK,
                directory: Advertisement::STORAGE_DIRECTORY,
                prefix: 'ad',
                placement: $targetPlacement,
            );
            $newlyStoredPath = $stored['path'];
            $attributes['banner_path'] = $newlyStoredPath;

            if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $newlyStoredPath) {
                $pathsToDelete[] = $oldPath;
            }
        } elseif ($removeBanner) {
            $attributes['banner_path'] = null;

            if (is_string($oldPath) && $oldPath !== '') {
                $pathsToDelete[] = $oldPath;
            }
        } elseif ($targetPlacement !== $advertisement->placement && $advertisement->hasBanner()) {
            $this->assertExistingBannerFitsPlacement($advertisement, $targetPlacement);
        }

        try {
            $updated = DB::transaction(static function () use ($advertisement, $attributes): Advertisement {
                $advertisement->fill($attributes);
                $advertisement->save();

                return $advertisement->refresh();
            });
        } catch (Throwable $exception) {
            if ($newlyStoredPath !== null) {
                $this->deleteStoredFiles([$newlyStoredPath]);
            }

            throw $exception;
        }

        if ($pathsToDelete !== []) {
            $this->deleteStoredFiles($pathsToDelete);
        }

        $this->clearCache();

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function toggleStatus(Advertisement $advertisement): Advertisement
    {
        $updated = DB::transaction(static function () use ($advertisement): Advertisement {
            $advertisement->is_active = ! $advertisement->is_active;
            $advertisement->save();

            return $advertisement->refresh();
        });

        $this->clearCache();

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(Advertisement $advertisement): void
    {
        $bannerPath = $advertisement->banner_path;

        DB::transaction(static function () use ($advertisement): void {
            $advertisement->delete();
        });

        if (is_string($bannerPath) && $bannerPath !== '') {
            $this->deleteStoredFiles([$bannerPath]);
        }

        $this->clearCache();
    }

    /**
     * {@inheritDoc}
     */
    public function resolveBannerImage(Advertisement $advertisement): ?array
    {
        $path = trim((string) ($advertisement->banner_path ?? ''));

        if ($path === '' || ! str_starts_with($path, Advertisement::STORAGE_DIRECTORY.'/')) {
            return null;
        }

        $filename = basename($path);

        return $this->uploader->resolve(
            diskName: Advertisement::STORAGE_DISK,
            directory: Advertisement::STORAGE_DIRECTORY,
            filename: $filename,
            pattern: Advertisement::BANNER_FILENAME_PATTERN,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function recordClick(Advertisement $advertisement): ?string
    {
        if (! $advertisement->isCurrentlyLive()) {
            return null;
        }

        $safeUrl = $advertisement->safeLinkUrl();

        if ($safeUrl === null) {
            return null;
        }

        DB::table('advertisements')
            ->where('id', $advertisement->id)
            ->increment('clicks_count');

        return $safeUrl;
    }

    /**
     * {@inheritDoc}
     */
    public function clearCache(): void
    {
        Cache::forget(Advertisement::CACHE_KEY);
    }

    /**
     * Verify an existing stored banner image satisfies the dimension rules when changing placement.
     */
    private function assertExistingBannerFitsPlacement(Advertisement $advertisement, AdPlacement $targetPlacement): void
    {
        $resolved = $this->resolveBannerImage($advertisement);

        if ($resolved === null) {
            return;
        }

        $dimensions = @getimagesize($resolved['path']);

        if ($dimensions === false) {
            return;
        }

        $error = $targetPlacement->validateBannerDimensions((int) $dimensions[0], (int) $dimensions[1]);

        if ($error !== null) {
            throw new InvalidArgumentException($error.' Unggah banner baru sesuai ukuran atau hapus banner lama terlebih dahulu.');
        }
    }

    /**
     * Normalize and validate business invariants before persistence.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeAttributes(array $data): array
    {
        $placementRaw = trim((string) ($data['placement'] ?? ''));

        if (! in_array($placementRaw, AdPlacement::values(), true)) {
            throw new InvalidArgumentException('Posisi iklan tidak dikenali.');
        }

        $placement = AdPlacement::from($placementRaw);
        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '') {
            throw new InvalidArgumentException('Judul / label iklan wajib diisi.');
        }

        $rawLink = trim((string) ($data['link_url'] ?? ''));
        $sanitizedLink = null;

        if ($rawLink !== '') {
            $sanitizedLink = SiteSetting::sanitizeExternalUrl($rawLink);

            if ($sanitizedLink === null) {
                throw new InvalidArgumentException('Tautan iklan harus diawali dengan http:// atau https:// dan valid.');
            }
        }

        $startsAt = $this->parseOptionalDateTime($data['starts_at'] ?? null);
        $endsAt = $this->parseOptionalDateTime($data['ends_at'] ?? null);

        if ($startsAt !== null && $endsAt !== null && $endsAt->lessThan($startsAt)) {
            throw new InvalidArgumentException('Tanggal berakhir tayang tidak boleh lebih awal dari tanggal mulai.');
        }

        $sizeHint = $this->nullableTrim($data['size_hint'] ?? null) ?? $placement->defaultSizeHint();
        $priority = max(0, min(65535, (int) ($data['priority'] ?? 0)));

        return [
            'placement' => $placement->value,
            'title' => $title,
            'description' => $this->nullableTrim($data['description'] ?? null),
            'sponsor_name' => $this->nullableTrim($data['sponsor_name'] ?? null),
            'badge_label' => $this->nullableTrim($data['badge_label'] ?? null),
            'size_hint' => $sizeHint,
            'alt_text' => $this->nullableTrim($data['alt_text'] ?? null),
            'link_url' => $sanitizedLink,
            'cta_text' => $this->nullableTrim($data['cta_text'] ?? null),
            'open_in_new_tab' => (bool) ($data['open_in_new_tab'] ?? true),
            'is_sponsored' => (bool) ($data['is_sponsored'] ?? true),
            'show_label' => (bool) ($data['show_label'] ?? true),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'priority' => $priority,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ];
    }

    /**
     * Apply whitelisted sorting rules with deterministic tie-breakers.
     *
     * @param  Builder<Advertisement>  $query
     */
    private function applySorting(Builder $query, string $sortBy, string $sortDir): void
    {
        $direction = in_array($sortDir, ['asc', 'desc'], true) ? $sortDir : null;

        if ($direction === null) {
            $query->orderBy('placement')
                ->orderByDesc('is_active')
                ->orderByDesc('priority')
                ->orderByDesc('id');

            return;
        }

        match ($sortBy) {
            'title' => $query->orderBy('title', $direction)->orderByDesc('id'),
            'placement' => $query->orderBy('placement', $direction)->orderByDesc('priority')->orderByDesc('id'),
            'is_active' => $query->orderBy('is_active', $direction)->orderByDesc('priority')->orderByDesc('id'),
            'priority' => $query->orderBy('priority', $direction)->orderByDesc('id'),
            'clicks_count' => $query->orderBy('clicks_count', $direction)->orderByDesc('id'),
            'created_at' => $query->orderBy('created_at', $direction)->orderByDesc('id'),
            default => $query->orderBy('placement')->orderByDesc('is_active')->orderByDesc('priority')->orderByDesc('id'),
        };
    }

    private function parseOptionalDateTime(mixed $value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value;
        }

        $trimmed = trim((string) ($value ?? ''));

        if ($trimmed === '') {
            return null;
        }

        try {
            return Carbon::parse($trimmed);
        } catch (Throwable) {
            throw new InvalidArgumentException('Format jadwal tayang iklan tidak valid.');
        }
    }

    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @param  list<string>  $paths
     */
    private function deleteStoredFiles(array $paths): void
    {
        $disk = Storage::disk(Advertisement::STORAGE_DISK);

        foreach (array_unique($paths) as $path) {
            if ($path !== '' && $disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }
}
