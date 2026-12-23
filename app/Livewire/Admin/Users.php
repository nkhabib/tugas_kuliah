<?php

namespace App\Livewire\Admin;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Concerns\HandlesActionErrors;
use App\Models\User;
use App\Services\User\UserContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Manajemen User')]
class Users extends Component
{
    use HandlesActionErrors, WithPagination;

    private const SORTABLE_COLUMNS = ['name', 'role', 'status', 'created_at'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'role', except: '')]
    public string $roleFilter = '';

    #[Url(as: 'sort', except: '')]
    public string $sortBy = '';

    #[Url(as: 'dir', except: '')]
    public string $sortDir = '';

    #[Url(as: 'per_page', except: 15)]
    public int $perPage = 15;

    public bool $showFormModal = false;

    public ?int $editingUserId = null;

    public string $name = '';

    public string $email = '';

    public string $role = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $statusMessage = '';

    public string $errorMessage = '';

    private UserContract $userService;

    /**
     * Inject the user service contract on every Livewire request.
     */
    public function boot(UserContract $userService): void
    {
        $this->userService = $userService;
    }

    /**
     * Authorize access to the user management page.
     */
    public function mount(): void
    {
        $this->ensurePermission(UserPermission::ViewUsers);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingRoleFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Cycle table sorting through ascending, descending, and default (unsorted).
     */
    public function sortByColumn(string $column): void
    {
        $this->ensurePermission(UserPermission::ViewUsers);

        if (! in_array($column, self::SORTABLE_COLUMNS, true)) {
            return;
        }

        if ($this->sortBy !== $column) {
            $this->sortBy = $column;
            $this->sortDir = 'asc';
        } elseif ($this->sortDir === 'asc') {
            $this->sortDir = 'desc';
        } else {
            $this->sortBy = '';
            $this->sortDir = '';
        }

        $this->resetPage();
    }

    public function updatingPerPage(): void
    {
        $this->perPage = in_array($this->perPage, [10, 15, 25, 50], true) ? $this->perPage : 15;
        $this->resetPage();
    }

    /**
     * Reset all active filters back to their default values.
     */
    public function resetFilters(): void
    {
        $this->ensurePermission(UserPermission::ViewUsers);

        $this->reset(['search', 'roleFilter', 'sortBy', 'sortDir']);
        $this->perPage = 15;
        $this->resetPage();
    }

    /**
     * Open the modal form in create mode.
     */
    public function openCreateModal(): void
    {
        $this->ensurePermission(UserPermission::CreateUsers);
        $this->clearFeedback();
        $this->resetForm();
        $this->showFormModal = true;
    }

    /**
     * Open the modal form populated with an existing non-Super Admin user.
     */
    public function openEditModal(int $userId): void
    {
        $this->ensurePermission(UserPermission::EditUsers);
        $this->clearFeedback();

        $target = $this->userService->findById($userId);

        if ($target === null) {
            $this->notifyError('User tidak ditemukan.');

            return;
        }

        if ($target->isSuperAdmin()) {
            $this->notifyError('Akun Super Admin dilindungi dan tidak dapat diubah melalui menu ini.');

            return;
        }

        $this->resetForm();
        $this->editingUserId = $target->id;
        $this->name = $target->name;
        $this->email = $target->email;
        $this->role = (string) ($target->roles->first()?->name ?? '');
        $this->showFormModal = true;
    }

    /**
     * Close the create/edit modal and clear form state.
     */
    public function closeModal(): void
    {
        $this->showFormModal = false;
        $this->resetForm();
    }

    /**
     * Persist a newly created or edited user.
     */
    public function save(): void
    {
        $isEditing = $this->editingUserId !== null;
        $this->ensurePermission($isEditing ? UserPermission::EditUsers : UserPermission::CreateUsers);
        $this->clearFeedback();

        $actor = Auth::user();

        if ($actor === null) {
            abort(403);
        }

        $this->email = Str::lower(trim($this->email));
        $this->role = Str::lower(trim($this->role));

        $validated = $this->validate(
            $this->formRules($isEditing),
            $this->formMessages(),
        );

        $this->executeSafely(
            function () use ($actor, $isEditing, $validated): void {
                if ($isEditing) {
                    $target = $this->userService->findById($this->editingUserId);

                    if ($target === null) {
                        $this->closeModal();
                        $this->notifyError('User tidak ditemukan.');

                        return;
                    }

                    $updated = $this->userService->update($actor, $target, $validated);
                    $this->closeModal();
                    $this->notifySuccess("Data user '{$updated->name}' berhasil diperbarui.");

                    return;
                }

                $created = $this->userService->create($actor, $validated);
                $this->closeModal();
                $this->resetPage();
                $this->notifySuccess("User '{$created->name}' berhasil ditambahkan.");
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Permanently delete a non-Super Admin user (excluding the acting user).
     */
    public function deleteUser(int $userId): void
    {
        $this->ensurePermission(UserPermission::DeleteUsers);
        $this->clearFeedback();

        $actor = Auth::user();

        if ($actor === null) {
            abort(403);
        }

        $target = $this->userService->findById($userId);

        if ($target === null) {
            $this->notifyError('User tidak ditemukan.');

            return;
        }

        $this->executeSafely(
            function () use ($actor, $target): void {
                $deletedName = $target->name;
                $this->userService->delete($actor, $target);
                $this->notifySuccess("User '{$deletedName}' berhasil dihapus.");
            },
            errorTitle: 'Gagal Menghapus',
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Format a role name into a human-readable label.
     */
    public function roleOptionLabel(string $roleName): string
    {
        return UserRole::tryFrom($roleName)?->label() ?? Str::headline($roleName);
    }

    /**
     * Determine whether any filter is currently active.
     */
    public function hasActiveFilters(): bool
    {
        return trim($this->search) !== ''
            || $this->roleFilter !== ''
            || $this->sortBy !== ''
            || $this->sortDir !== '';
    }

    public function render(): View
    {
        $this->ensurePermission(UserPermission::ViewUsers);

        $currentUser = Auth::user();
        $perPage = in_array($this->perPage, [10, 15, 25, 50], true) ? $this->perPage : 15;

        $users = $this->userService->paginate([
            'search' => $this->search,
            'role' => $this->roleFilter,
            'sort_by' => $this->sortBy,
            'sort_dir' => $this->sortDir,
        ], $perPage);

        return view('livewire.admin.users', [
            'users' => $users,
            'stats' => $this->userService->getOverviewStats(),
            'filterRoles' => $this->userService->listFilterRoles(),
            'assignableRoles' => $this->userService->listAssignableRoles(),
            'currentUser' => $currentUser,
            'hasActiveFilters' => $this->hasActiveFilters(),
            'canCreate' => $currentUser?->can(UserPermission::CreateUsers->value) ?? false,
            'canEdit' => $currentUser?->can(UserPermission::EditUsers->value) ?? false,
            'canDelete' => $currentUser?->can(UserPermission::DeleteUsers->value) ?? false,
        ]);
    }

    /**
     * Build validation rules for create or edit mode.
     *
     * @return array<string, mixed>
     */
    private function formRules(bool $isEditing): array
    {
        $passwordRules = $isEditing
            ? ['nullable', 'string', Password::defaults(), 'confirmed']
            : ['required', 'string', Password::defaults(), 'confirmed'];

        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->editingUserId),
            ],
            'role' => [
                'required',
                'string',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
                Rule::notIn([UserRole::SuperAdmin->value]),
            ],
            'password' => $passwordRules,
        ];
    }

    /**
     * Build Indonesian validation error messages.
     *
     * @return array<string, string>
     */
    private function formMessages(): array
    {
        return [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.min' => 'Nama lengkap minimal 2 karakter.',
            'name.max' => 'Nama lengkap maksimal 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email tersebut sudah terdaftar.',
            'role.required' => 'Role wajib dipilih.',
            'role.exists' => 'Role yang dipilih tidak valid.',
            'role.not_in' => 'Role Super Admin tidak dapat ditetapkan melalui menu ini.',
            'password.required' => 'Password wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ];
    }

    /**
     * Ensure the current authenticated user holds the required permission.
     */
    private function ensurePermission(UserPermission $permission): void
    {
        $user = Auth::user();

        abort_unless($user !== null && $user->can($permission->value), 403);
    }

    /**
     * Reset form fields and validation errors.
     */
    private function resetForm(): void
    {
        $this->reset(['editingUserId', 'name', 'email', 'role', 'password', 'password_confirmation']);
        $this->resetValidation();
    }

    /**
     * Reset status and error feedback banners.
     */
    private function clearFeedback(): void
    {
        $this->statusMessage = '';
        $this->errorMessage = '';
    }

    /**
     * Set success banner text and dispatch a SweetAlert2 notification.
     */
    private function notifySuccess(string $message, string $title = 'Berhasil'): void
    {
        $this->statusMessage = $message;
        $this->dispatch('swal-notify', icon: 'success', title: $title, text: $message);
    }

    /**
     * Set error banner text and dispatch a SweetAlert2 notification.
     */
    private function notifyError(string $message, string $title = 'Gagal'): void
    {
        $this->errorMessage = $message;
        $this->dispatch('swal-notify', icon: 'error', title: $title, text: $message);
    }
}
