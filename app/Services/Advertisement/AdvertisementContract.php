<?php

namespace App\Services\Advertisement;

use App\Enums\AdPlacement;
use App\Models\Advertisement;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;

#[Bind(AdvertisementServices::class)]
interface AdvertisementContract
{
    /**
     * Paginate advertisements with search, placement, status filters, and whitelisted sorting.
     *
     * @param  array{search?: string, placement?: string, status?: string, sort_by?: string, sort_dir?: string}  $filters
     * @return LengthAwarePaginator<int, Advertisement>
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Compute aggregate statistics for the admin advertisement overview cards.
     *
     * @return array{
     *     total_count: int,
     *     live_slots_count: int,
     *     inactive_count: int,
     *     with_banner_count: int,
     *     total_clicks: int,
     * }
     */
    public function getOverviewStats(): array;

    /**
     * Resolve one advertisement per homepage placement slot by picking randomly from the top 3 active & scheduled ads.
     *
     * @return array<string, ?Advertisement>
     */
    public function getActiveSlotsForHomepage(): array;

    /**
     * Build a summary of all homepage placements with their currently live ad count and top active candidates.
     *
     * @return array<string, array{placement: AdPlacement, active_ad: ?Advertisement, existing_ad: ?Advertisement, total_count: int, live_count: int}>
     */
    public function getPlacementSummary(): array;

    /**
     * Find an advertisement record by ID or return null.
     */
    public function findById(int $id): ?Advertisement;

    /**
     * Find the existing advertisement assigned to a placement slot, if any.
     */
    public function findByPlacement(string $placement): ?Advertisement;

    /**
     * Create a new advertisement record with optional validated banner upload.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?UploadedFile $banner = null): Advertisement;

    /**
     * Update an existing advertisement record with optional banner replacement or removal.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Advertisement $advertisement, array $data, ?UploadedFile $banner = null, bool $removeBanner = false): Advertisement;

    /**
     * Toggle an advertisement's active visibility flag.
     */
    public function toggleStatus(Advertisement $advertisement): Advertisement;

    /**
     * Delete an advertisement and remove its stored banner file after commit.
     */
    public function delete(Advertisement $advertisement): void;

    /**
     * Resolve a private banner file for secure HTTP streaming.
     *
     * @return array{path: string, mime: string, last_modified: int, etag: string}|null
     */
    public function resolveBannerImage(Advertisement $advertisement): ?array;

    /**
     * Atomically record a click for a live advertisement and return its safe destination URL.
     */
    public function recordClick(Advertisement $advertisement): ?string;

    /**
     * Clear the cached active advertisement records.
     */
    public function clearCache(): void;
}
