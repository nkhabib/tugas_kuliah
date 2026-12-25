<?php

namespace App\Services\ActivityLog;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Models\Activity;
use Throwable;

class ActivityLogServices implements ActivityLogContract
{
    /**
     * {@inheritDoc}
     *
     * Sensitive key redaction and HTTP request context (IP & user agent) are
     * applied globally via Activity::beforeLogging() in AppServiceProvider.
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
    ): ?Activity {
        $logger = activity($logName)
            ->event($event)
            ->withProperties($properties);

        if ($attributeChanges !== []) {
            $logger->withChanges($attributeChanges);
        }

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        if ($anonymous) {
            $logger->causedByAnonymous();
        } elseif ($causer !== null) {
            $logger->causedBy($causer);
        } elseif (Auth::guard('web')->check()) {
            $logger->causedBy(Auth::guard('web')->user());
        }

        $activity = $logger->log($description);

        return $activity instanceof Activity ? $activity : null;
    }

    /**
     * {@inheritDoc}
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = $this->buildFilteredQuery($filters)
            ->with(['causer', 'subject']);

        $sort = ($filters['sort'] ?? 'latest') === 'oldest' ? 'asc' : 'desc';

        return $query
            ->orderBy('created_at', $sort)
            ->orderBy('id', $sort)
            ->paginate($perPage);
    }

    /**
     * {@inheritDoc}
     */
    public function getStats(array $filters = []): array
    {
        $filteredQuery = $this->buildFilteredQuery($filters);

        $totalCount = (clone $filteredQuery)->count();
        $todayCount = Activity::query()
            ->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
            ->count();

        $activeUsersCount = (clone $filteredQuery)
            ->where('causer_type', (new User)->getMorphClass())
            ->whereNotNull('causer_id')
            ->distinct('causer_id')
            ->count('causer_id');

        $authCount = (clone $filteredQuery)
            ->where('log_name', 'auth')
            ->count();

        return [
            'total_count' => $totalCount,
            'today_count' => $todayCount,
            'active_users_count' => $activeUsersCount,
            'auth_count' => $authCount,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getFilterOptions(): array
    {
        $users = User::query()
            ->select(['id', 'name', 'email'])
            ->orderBy('name')
            ->get();

        $logNames = Activity::query()
            ->whereNotNull('log_name')
            ->distinct()
            ->orderBy('log_name')
            ->pluck('log_name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->values()
            ->all();

        $events = Activity::query()
            ->whereNotNull('event')
            ->distinct()
            ->orderBy('event')
            ->pluck('event')
            ->map(static fn (mixed $event): string => (string) $event)
            ->values()
            ->all();

        return [
            'users' => $users,
            'log_names' => $logNames,
            'events' => $events,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?Activity
    {
        return Activity::query()
            ->with(['causer', 'subject'])
            ->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function getTimelineForSubject(Model $subject, int $limit = 10, string $group = 'all'): array
    {
        $groupEvents = match ($group) {
            'edit' => ['created', 'updated', 'content_updated', 'categories_assigned'],
            'publish' => ['published', 'unpublished', 'publish_requested', 'publish_request_cancelled', 'publish_rejected'],
            'request' => [
                'publish_requested', 'publish_request_cancelled', 'publish_rejected',
                'edit_requested', 'edit_request_cancelled', 'edit_request_approved', 'edit_request_rejected',
                'unpublish_requested', 'unpublish_request_cancelled', 'unpublish_request_approved', 'unpublish_request_rejected',
                'delete_requested', 'delete_request_cancelled', 'delete_request_approved', 'delete_request_rejected',
            ],
            'delete' => ['deleted', 'restored', 'force_deleted'],
            default => null,
        };

        $query = Activity::query()
            ->with(['causer'])
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($groupEvents !== null) {
            $query->whereIn('event', $groupEvents);
        }

        // Fetch rows cleanly and skip redundant automatic "updated" entries that only touched status/request columns
        // because dedicated domain events (published, edit_requested, etc.) already describe those actions clearly.
        $redundantKeys = [
            'status',
            'published_at',
            'updated_at',
            'edit_request_status',
            'edit_request_type',
            'edit_request_reason',
            'edit_requested_by',
            'edit_requested_at',
            'edit_request_reviewed_by',
            'edit_request_reviewed_at',
            'edit_request_rejection_reason',
        ];

        $all = $query->get()->reject(static function (Activity $activity) use ($redundantKeys): bool {
            if ($activity->event !== 'updated') {
                return false;
            }

            $changes = $activity->attribute_changes?->toArray() ?? [];
            $attributes = is_array($changes['attributes'] ?? null) ? $changes['attributes'] : [];

            if ($attributes === []) {
                return true;
            }

            $meaningful = array_diff(array_keys($attributes), $redundantKeys);

            return $meaningful === [];
        })->values();

        $safeLimit = max(1, min(100, $limit));
        $total = $all->count();

        return [
            'items' => $all->take($safeLimit)->values(),
            'total' => $total,
            'has_more' => $total > $safeLimit,
        ];
    }

    /**
     * Build the base filtered query for activity log listing and stats.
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
     * @return Builder<Activity>
     */
    private function buildFilteredQuery(array $filters): Builder
    {
        $query = Activity::query();

        $causerId = $filters['causer_id'] ?? null;

        if ($causerId === 'system') {
            $query->whereNull('causer_id');
        } elseif ($causerId !== null && $causerId !== '' && ctype_digit((string) $causerId)) {
            $query
                ->where('causer_type', (new User)->getMorphClass())
                ->where('causer_id', (int) $causerId);
        }

        $logName = trim((string) ($filters['log_name'] ?? ''));

        if ($logName !== '') {
            $query->where('log_name', $logName);
        }

        $event = trim((string) ($filters['event'] ?? ''));

        if ($event !== '') {
            $query->where('event', $event);
        }

        $dateFrom = $this->parseDate($filters['date_from'] ?? null);

        if ($dateFrom !== null) {
            $query->where('created_at', '>=', $dateFrom->copy()->startOfDay());
        }

        $dateTo = $this->parseDate($filters['date_to'] ?? null);

        if ($dateTo !== null) {
            $query->where('created_at', '<=', $dateTo->copy()->endOfDay());
        }

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $pattern = '%'.$escaped.'%';

            $query->where(function (Builder $subQuery) use ($pattern): void {
                $subQuery
                    ->where('description', 'like', $pattern)
                    ->orWhere('log_name', 'like', $pattern)
                    ->orWhere('event', 'like', $pattern)
                    ->orWhere('properties->ip_address', 'like', $pattern)
                    ->orWhere('properties->email', 'like', $pattern)
                    ->orWhereHasMorph('causer', [User::class], function (Builder $causerQuery) use ($pattern): void {
                        $causerQuery
                            ->where('name', 'like', $pattern)
                            ->orWhere('email', 'like', $pattern);
                    });
            });
        }

        return $query;
    }

    /**
     * Parse a Y-m-d date filter string safely in the application timezone.
     */
    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('Y-m-d', trim($value), config('app.timezone'));

            return $date instanceof Carbon ? $date : null;
        } catch (Throwable) {
            return null;
        }
    }
}
