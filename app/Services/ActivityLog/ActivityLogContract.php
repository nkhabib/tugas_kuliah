<?php

namespace App\Services\ActivityLog;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

#[Bind(ActivityLogServices::class)]
interface ActivityLogContract
{
    /**
     * Record a structured activity log entry with automatic sensitive-field redaction and request context.
     *
     * @param  array<string, mixed>  $properties
     * @param  array<string, mixed>  $attributeChanges
     */
    public function record(
        string $logName,
        string $event,
        string $description,
        ?Model $subject = null,
        ?User $causer = null,
        array $properties = [],
        array $attributeChanges = [],
        bool $anonymous = false,
    ): ?Activity;

    /**
     * Paginate activity logs using the supplied filter criteria.
     *
     * @param  array{
     *     search?: string,
     *     causer_id?: string|int|null,
     *     log_name?: string,
     *     event?: string,
     *     date_from?: string,
     *     date_to?: string,
     *     sort?: string,
     * }  $filters
     * @return LengthAwarePaginator<int, Activity>
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator;

    /**
     * Get summary statistics for the activity log overview cards.
     *
     * @param  array{
     *     search?: string,
     *     causer_id?: string|int|null,
     *     log_name?: string,
     *     event?: string,
     *     date_from?: string,
     *     date_to?: string,
     *     sort?: string,
     * }  $filters
     * @return array{
     *     total_count: int,
     *     today_count: int,
     *     active_users_count: int,
     *     auth_count: int,
     * }
     */
    public function getStats(array $filters = []): array;

    /**
     * Get dropdown filter options for users, log categories, and events.
     *
     * @return array{
     *     users: Collection<int, User>,
     *     log_names: list<string>,
     *     events: list<string>,
     * }
     */
    public function getFilterOptions(): array;

    /**
     * Find a single activity log entry with its causer and subject relations.
     */
    public function findById(int $id): ?Activity;

    /**
     * Retrieve a clean chronological timeline for a specific subject model (latest first),
     * filtering out redundant low-level update rows that duplicate domain events.
     *
     * @return array{items: Collection<int, Activity>, total: int, has_more: bool}
     */
    public function getTimelineForSubject(Model $subject, int $limit = 10, string $group = 'all'): array;
}
