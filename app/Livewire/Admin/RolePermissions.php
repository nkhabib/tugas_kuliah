<?php

namespace App\Livewire\Admin;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Concerns\HandlesActionErrors;
use App\Models\User;
use App\Services\RolePermission\RolePermissionContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Role;

#[Layout('layouts.app')]
#[Title('Role & Izin')]
class RolePermissions extends Component
{
    use HandlesActionErrors;

    public string $activeTab = 'roles';

    public ?int $selectedRoleId = null;

    /** @var list<string> */
    public array $rolePermissions = [];

    public string $newRoleName = '';

    public string $userSearch = '';

    public ?int $selectedUserId = null;

    public string $selectedUserRole = '';

    /** @var list<string> */
    public array $userDirectPermissions = [];

    public string $statusMessage = '';

    public string $errorMessage = '';

    private RolePermissionContract $rolePermissionService;

    /**
     * Inject the role & permission service contract on every Livewire request.
     */
    public function boot(RolePermissionContract $rolePermissionService): void
    {
        $this->rolePermissionService = $rolePermissionService;
    }

    /**
     * Authorize role & permission management access and initialize selections.
     */
    public function mount(): void
    {
        $this->ensureAuthorized();

        $firstRole = $this->rolePermissionService->listRoles()->first();

        if ($firstRole !== null) {
            $this->selectRole($firstRole->id, clearFeedback: false);
        }

        $firstUser = $this->rolePermissionService->listUsers()->first();

        if ($firstUser !== null) {
            $this->selectUser($firstUser->id, clearFeedback: false);
        }
    }

    /**
     * Switch between the role matrix tab and user access tab.
     */
    public function switchTab(string $tab): void
    {
        $this->ensureAuthorized();
        $this->clearFeedback();
        $this->activeTab = in_array($tab, ['roles', 'users'], true) ? $tab : 'roles';
    }

    /**
     * Select a role to inspect and edit its assigned permissions.
     */
    public function selectRole(int $roleId, bool $clearFeedback = true): void
    {
        $this->ensureAuthorized();

        if ($clearFeedback) {
            $this->clearFeedback();
        }

        $role = Role::query()->where('guard_name', 'web')->with('permissions')->find($roleId);

        if ($role === null) {
            $this->selectedRoleId = null;
            $this->rolePermissions = [];

            return;
        }

        $this->selectedRoleId = $role->id;
        $this->rolePermissions = $role->permissions->pluck('name')->values()->all();
    }

    /**
     * Create a new custom role.
     */
    public function createRole(): void
    {
        $this->ensureAuthorized();
        $this->clearFeedback();

        $this->newRoleName = Str::lower(trim($this->newRoleName));

        $validated = $this->validate([
            'newRoleName' => [
                'required',
                'string',
                'min:2',
                'max:50',
                'regex:/^[a-z0-9_-]+$/',
                Rule::unique('roles', 'name')->where('guard_name', 'web'),
            ],
        ], [
            'newRoleName.required' => 'Nama role wajib diisi.',
            'newRoleName.min' => 'Nama role minimal 2 karakter.',
            'newRoleName.max' => 'Nama role maksimal 50 karakter.',
            'newRoleName.regex' => 'Nama role hanya boleh huruf kecil, angka, tanda hubung (-), atau garis bawah (_).',
            'newRoleName.unique' => 'Role tersebut sudah terdaftar.',
        ]);

        $this->executeSafely(
            function () use ($validated): void {
                $role = $this->rolePermissionService->createRole($validated['newRoleName']);

                $this->newRoleName = '';
                $this->selectRole($role->id, clearFeedback: false);
                $this->notifySuccess("Role '{$role->name}' berhasil ditambahkan.");
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Select all web-guard permissions for the currently selected role.
     */
    public function selectAllRolePermissions(): void
    {
        $this->ensureAuthorized();
        $this->clearFeedback();

        if ($this->selectedRoleId === null) {
            return;
        }

        $this->rolePermissions = $this->rolePermissionService
            ->listPermissions()
            ->pluck('name')
            ->values()
            ->all();
    }

    /**
     * Clear all selected permissions for the currently selected role.
     */
    public function clearRolePermissions(): void
    {
        $this->ensureAuthorized();
        $this->clearFeedback();

        if ($this->selectedRoleId === null) {
            return;
        }

        $this->rolePermissions = [];
    }

    /**
     * Save permissions assigned to the currently selected role.
     */
    public function saveRolePermissions(): void
    {
        $this->ensureAuthorized();
        $this->clearFeedback();

        if ($this->selectedRoleId === null) {
            $this->notifyError('Pilih role terlebih dahulu.');

            return;
        }

        $role = Role::query()->where('guard_name', 'web')->find($this->selectedRoleId);

        if ($role === null) {
            $this->notifyError('Role yang dipilih tidak ditemukan.');

            return;
        }

        $validated = $this->validate([
            'rolePermissions' => ['array'],
            'rolePermissions.*' => [
                'string',
                Rule::exists('permissions', 'name')->where('guard_name', 'web'),
            ],
        ]);

        $this->executeSafely(
            function () use ($role, $validated): void {
                $updated = $this->rolePermissionService->syncRolePermissions($role, $validated['rolePermissions'] ?? []);
                $this->rolePermissions = $updated->permissions->pluck('name')->values()->all();
                $this->notifySuccess("Izin akses untuk role '{$updated->name}' berhasil diperbarui.");
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Delete a custom (non-core) role.
     */
    public function deleteRole(int $roleId): void
    {
        $this->ensureAuthorized();
        $this->clearFeedback();

        $role = Role::query()->where('guard_name', 'web')->find($roleId);

        if ($role === null) {
            $this->notifyError('Role tidak ditemukan.');

            return;
        }

        $this->executeSafely(
            function () use ($role, $roleId): void {
                $roleName = $role->name;
                $this->rolePermissionService->deleteRole($role);

                if ($this->selectedRoleId === $roleId) {
                    $fallback = $this->rolePermissionService->listRoles()->first();
                    $this->selectedRoleId = $fallback?->id;
                    $this->rolePermissions = $fallback?->permissions->pluck('name')->values()->all() ?? [];
                }

                $this->notifySuccess("Role '{$roleName}' berhasil dihapus.");
            },
            errorTitle: 'Gagal Menghapus',
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Select a user to manage their role and direct permissions.
     */
    public function selectUser(int $userId, bool $clearFeedback = true): void
    {
        $this->ensureAuthorized();

        if ($clearFeedback) {
            $this->clearFeedback();
        }

        $target = User::query()->with(['roles', 'permissions'])->find($userId);

        if ($target === null) {
            $this->selectedUserId = null;
            $this->selectedUserRole = '';
            $this->userDirectPermissions = [];

            return;
        }

        $this->selectedUserId = $target->id;
        $this->selectedUserRole = (string) ($target->roles->first()?->name ?? '');
        $this->userDirectPermissions = $target->permissions->pluck('name')->values()->all();
    }

    /**
     * Select all web-guard direct permissions for the currently selected user.
     */
    public function selectAllUserPermissions(): void
    {
        $this->ensureAuthorized();
        $this->clearFeedback();

        if ($this->selectedUserId === null) {
            return;
        }

        $this->userDirectPermissions = $this->rolePermissionService
            ->listPermissions()
            ->pluck('name')
            ->values()
            ->all();
    }

    /**
     * Clear all selected direct permissions for the currently selected user.
     */
    public function clearUserPermissions(): void
    {
        $this->ensureAuthorized();
        $this->clearFeedback();

        if ($this->selectedUserId === null) {
            return;
        }

        $this->userDirectPermissions = [];
    }

    /**
     * Save the selected user's role and direct permissions.
     */
    public function saveUserAccess(): void
    {
        $this->ensureAuthorized();
        $this->clearFeedback();

        $actor = Auth::user();

        if ($actor === null || $this->selectedUserId === null) {
            $this->notifyError('Pilih user terlebih dahulu.');

            return;
        }

        $target = User::query()->find($this->selectedUserId);

        if ($target === null) {
            $this->notifyError('User tidak ditemukan.');

            return;
        }

        $validated = $this->validate([
            'selectedUserRole' => [
                'required',
                'string',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
            ],
            'userDirectPermissions' => ['array'],
            'userDirectPermissions.*' => [
                'string',
                Rule::exists('permissions', 'name')->where('guard_name', 'web'),
            ],
        ], [
            'selectedUserRole.required' => 'Role user wajib dipilih.',
            'selectedUserRole.exists' => 'Role yang dipilih tidak valid.',
        ]);

        $this->executeSafely(
            function () use ($actor, $target, $validated): void {
                $updated = $this->rolePermissionService->updateUserAccess(
                    $actor,
                    $target,
                    $validated['selectedUserRole'],
                    $validated['userDirectPermissions'] ?? [],
                );

                $this->selectedUserRole = (string) ($updated->roles->first()?->name ?? '');
                $this->userDirectPermissions = $updated->permissions->pluck('name')->values()->all();
                $this->notifySuccess("Hak akses untuk '{$updated->name}' berhasil diperbarui.");
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    public function render(): View
    {
        $roles = $this->rolePermissionService->listRoles();
        $permissions = $this->rolePermissionService->listPermissions();
        $users = $this->rolePermissionService->listUsers($this->userSearch);
        $stats = $this->rolePermissionService->getOverviewStats();

        $selectedRole = $this->selectedRoleId !== null
            ? $roles->firstWhere('id', $this->selectedRoleId)
            : null;

        $selectedUser = $this->selectedUserId !== null
            ? User::query()->with(['roles', 'permissions'])->find($this->selectedUserId)
            : null;

        return view('livewire.admin.role-permissions', [
            'stats' => $stats,
            'roles' => $roles,
            'permissions' => $permissions,
            'users' => $users,
            'selectedRole' => $selectedRole,
            'selectedUser' => $selectedUser,
            'coreRoles' => UserRole::values(),
            'corePermissions' => UserPermission::values(),
        ]);
    }

    /**
     * Ensure the current authenticated user is authorized to manage roles and permissions.
     */
    private function ensureAuthorized(): void
    {
        $user = Auth::user();

        abort_unless($user !== null && $user->can(UserPermission::ManageRoles->value), 403);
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
