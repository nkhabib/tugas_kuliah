<?php

namespace App\Livewire\Admin;

use App\Enums\UserPermission;
use App\Models\Article;
use App\Models\Category;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\ActivityLog\ActivityLogContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;

#[Layout('layouts.app')]
#[Title('Log Aktivitas')]
class ActivityLogs extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'user', except: '')]
    public string $causerId = '';

    #[Url(as: 'category', except: '')]
    public string $logName = '';

    #[Url(except: '')]
    public string $event = '';

    #[Url(as: 'from', except: '')]
    public string $dateFrom = '';

    #[Url(as: 'to', except: '')]
    public string $dateTo = '';

    #[Url(except: 'latest')]
    public string $sort = 'latest';

    #[Url(as: 'per_page', except: 20)]
    public int $perPage = 20;

    public ?int $selectedActivityId = null;

    private ActivityLogContract $activityLogService;

    /**
     * Inject the activity log service contract on every Livewire request.
     */
    public function boot(ActivityLogContract $activityLogService): void
    {
        $this->activityLogService = $activityLogService;
    }

    /**
     * Authorize access to the activity log viewer.
     */
    public function mount(): void
    {
        $this->ensureAuthorized();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingCauserId(): void
    {
        $this->resetPage();
    }

    public function updatingLogName(): void
    {
        $this->resetPage();
    }

    public function updatingEvent(): void
    {
        $this->resetPage();
    }

    public function updatingDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatingDateTo(): void
    {
        $this->resetPage();
    }

    public function updatingSort(): void
    {
        $this->resetPage();
    }

    public function updatingPerPage(): void
    {
        $this->perPage = in_array($this->perPage, [10, 20, 50, 100], true) ? $this->perPage : 20;
        $this->resetPage();
    }

    /**
     * Reset all active filters back to their default values.
     */
    public function resetFilters(): void
    {
        $this->ensureAuthorized();

        $this->reset(['search', 'causerId', 'logName', 'event', 'dateFrom', 'dateTo']);
        $this->sort = 'latest';
        $this->perPage = 20;
        $this->resetPage();
    }

    /**
     * Open the read-only detail modal for a specific activity log entry.
     */
    public function showDetail(int $activityId): void
    {
        $this->ensureAuthorized();

        $this->selectedActivityId = $this->activityLogService->findById($activityId)?->id;
    }

    /**
     * Close the activity detail modal.
     */
    public function closeDetail(): void
    {
        $this->selectedActivityId = null;
    }

    /**
     * Format a log category name into a readable Indonesian label.
     */
    public function logNameLabel(?string $logName): string
    {
        return match ($logName) {
            'auth' => 'Autentikasi',
            'profile' => 'Profil',
            'roles' => 'Role',
            'permissions' => 'Izin',
            'users' => 'User',
            'categories' => 'Kategori Artikel',
            'settings' => 'Konfigurasi Website',
            'articles' => 'Artikel',
            null, '' => 'Umum',
            default => Str::headline($logName),
        };
    }

    /**
     * Format an activity event key into a readable Indonesian label.
     */
    public function eventLabel(?string $event): string
    {
        return match ($event) {
            'login' => 'Login',
            'login_failed' => 'Login Gagal',
            'logout' => 'Logout',
            'password_reset_requested' => 'Minta Reset Password',
            'password_reset' => 'Reset Password',
            'password_updated' => 'Ubah Password',
            'created' => 'Dibuat',
            'updated' => 'Diperbarui',
            'deleted' => 'Dihapus',
            'permissions_synced' => 'Sinkronisasi Izin',
            'access_updated' => 'Ubah Hak Akses',
            'categories_assigned' => 'Pilih Kategori',
            'published' => 'Diterbitkan',
            'unpublished' => 'Batal Terbit',
            'publish_requested' => 'Ajukan Publish',
            'publish_request_cancelled' => 'Batal Ajukan Publish',
            'publish_rejected' => 'Pengajuan Publish Ditolak',
            'edit_requested' => 'Ajukan Edit',
            'edit_request_cancelled' => 'Batal Ajukan Edit',
            'edit_request_approved' => 'Izin Edit Disetujui',
            'edit_request_rejected' => 'Izin Edit Ditolak',
            'unpublish_requested' => 'Ajukan Unpublish',
            'unpublish_request_cancelled' => 'Batal Ajukan Unpublish',
            'unpublish_request_approved' => 'Unpublish Disetujui',
            'unpublish_request_rejected' => 'Unpublish Ditolak',
            'delete_requested' => 'Ajukan Hapus',
            'delete_request_cancelled' => 'Batal Ajukan Hapus',
            'delete_request_approved' => 'Hapus Disetujui',
            'delete_request_rejected' => 'Hapus Ditolak',
            'restored' => 'Dipulihkan',
            'force_deleted' => 'Hapus Permanen',
            null, '' => 'Aktivitas',
            default => Str::headline($event),
        };
    }

    /**
     * Choose a badge visual variant for an activity event.
     */
    public function eventBadgeVariant(?string $event): string
    {
        return match ($event) {
            'login', 'created', 'edit_request_approved', 'unpublish_request_approved', 'delete_request_approved' => 'success',
            'login_failed', 'deleted', 'publish_rejected', 'edit_request_rejected', 'unpublish_request_rejected', 'delete_request_rejected' => 'danger',
            'logout', 'password_reset_requested', 'password_reset', 'password_updated', 'permissions_synced', 'access_updated', 'edit_requested', 'unpublish_requested', 'delete_requested' => 'accent',
            default => 'neutral',
        };
    }

    /**
     * Format a subject reference cleanly for display.
     */
    public function subjectLabel(Activity $activity): string
    {
        if ($activity->subject_type === null) {
            return '—';
        }

        $type = class_basename($activity->subject_type);

        if ($activity->subject instanceof User) {
            return "User: {$activity->subject->name}";
        }

        if ($activity->subject instanceof Category) {
            return "Kategori: {$activity->subject->name}";
        }

        if ($activity->subject instanceof Article) {
            return "Artikel: {$activity->subject->title}";
        }

        if ($activity->subject instanceof SiteSetting) {
            return 'Konfigurasi Website';
        }

        if ($activity->subject !== null && isset($activity->subject->name)) {
            return "{$type}: {$activity->subject->name}";
        }

        return "{$type} #{$activity->subject_id}";
    }

    /**
     * Format any diff value into a human-readable string.
     */
    public function formatValue(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if (is_array($value)) {
            if ($value === []) {
                return '[]';
            }

            if (array_is_list($value)) {
                return implode(', ', array_map(fn (mixed $item): string => $this->formatValue($item), $value));
            }

            return (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return (string) $value;
    }

    /**
     * Determine whether any filter is currently active.
     */
    public function hasActiveFilters(): bool
    {
        return trim($this->search) !== ''
            || $this->causerId !== ''
            || $this->logName !== ''
            || $this->event !== ''
            || $this->dateFrom !== ''
            || $this->dateTo !== ''
            || $this->sort !== 'latest';
    }

    public function render(): View
    {
        $filters = [
            'search' => $this->search,
            'causer_id' => $this->causerId,
            'log_name' => $this->logName,
            'event' => $this->event,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'sort' => $this->sort,
        ];

        $perPage = in_array($this->perPage, [10, 20, 50, 100], true) ? $this->perPage : 20;
        $activities = $this->activityLogService->paginate($filters, $perPage);
        $stats = $this->activityLogService->getStats($filters);
        $options = $this->activityLogService->getFilterOptions();

        $selectedActivity = $this->selectedActivityId !== null
            ? $this->activityLogService->findById($this->selectedActivityId)
            : null;

        return view('livewire.admin.activity-logs', [
            'activities' => $activities,
            'stats' => $stats,
            'users' => $options['users'],
            'logNames' => $options['log_names'],
            'events' => $options['events'],
            'selectedActivity' => $selectedActivity,
            'retentionDays' => (int) config('activitylog.clean_after_days', 90),
            'hasActiveFilters' => $this->hasActiveFilters(),
        ]);
    }

    /**
     * Ensure the current authenticated user holds the activity_logs.view permission.
     */
    private function ensureAuthorized(): void
    {
        $user = Auth::user();

        abort_unless($user !== null && $user->can(UserPermission::ViewActivityLogs->value), 403);
    }
}
