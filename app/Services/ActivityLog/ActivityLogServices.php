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
