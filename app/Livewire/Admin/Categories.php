<?php

namespace App\Livewire\Admin;

use App\Enums\UserPermission;
use App\Livewire\Concerns\HandlesActionErrors;
use App\Services\Category\CategoryContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Kategori Artikel')]
class Categories extends Component
{
    use HandlesActionErrors, WithPagination;

    private const SORTABLE_COLUMNS = ['name', 'slug', 'is_active', 'created_at'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(as: 'sort', except: '')]
    public string $sortBy = '';

    #[Url(as: 'dir', except: '')]
    public string $sortDir = '';

    #[Url(as: 'per_page', except: 15)]
    public int $perPage = 15;

    public bool $showFormModal = false;

    public ?int $editingCategoryId = null;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public bool $is_active = true;

    public bool $slugManuallyEdited = false;

    public string $statusMessage = '';

    public string $errorMessage = '';

    private CategoryContract $categoryService;

    /**
     * Inject the category service contract on every Livewire request.
     */
    public function boot(CategoryContract $categoryService): void
    {
        $this->categoryService = $categoryService;
    }

    /**
     * Authorize access to the category management page.
     */
    public function mount(): void
    {
        $this->ensurePermission(UserPermission::ViewCategories);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedName(string $value): void
    {
        if (! $this->slugManuallyEdited) {
            $this->slug = Str::slug($value);
        }
    }

    public function updatedSlug(): void
    {
        $this->slugManuallyEdited = trim($this->slug) !== '';
    }

    /**
     * Cycle table sorting through ascending, descending, and default (unsorted).
     */
    public function sortByColumn(string $column): void
    {
        $this->ensurePermission(UserPermission::ViewCategories);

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
        $this->ensurePermission(UserPermission::ViewCategories);

        $this->reset(['search', 'statusFilter', 'sortBy', 'sortDir']);
        $this->perPage = 15;
        $this->resetPage();
    }

    /**
     * Open the modal form in create mode.
     */
    public function openCreateModal(): void
    {
        $this->ensurePermission(UserPermission::CreateCategories);
        $this->clearFeedback();
        $this->resetForm();
        $this->showFormModal = true;
    }

    /**
     * Open the modal form populated with an existing category.
     */
    public function openEditModal(int $categoryId): void
    {
        $this->ensurePermission(UserPermission::EditCategories);
        $this->clearFeedback();

        $category = $this->categoryService->findById($categoryId);

        if ($category === null) {
            $this->notifyError('Kategori tidak ditemukan.');

            return;
        }

        $this->resetForm();
        $this->editingCategoryId = $category->id;
        $this->name = $category->name;
        $this->slug = $category->slug;
        $this->description = (string) ($category->description ?? '');
        $this->is_active = $category->is_active;
        $this->slugManuallyEdited = true;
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
     * Persist a newly created or edited category.
     */
    public function save(): void
    {
        $isEditing = $this->editingCategoryId !== null;
        $this->ensurePermission($isEditing ? UserPermission::EditCategories : UserPermission::CreateCategories);
        $this->clearFeedback();

        $this->name = trim($this->name);
        $this->slug = Str::slug(trim($this->slug) !== '' ? $this->slug : $this->name);
        $this->description = trim($this->description);

        $validated = $this->validate(
            $this->formRules(),
            $this->formMessages(),
        );

        $this->executeSafely(
            function () use ($isEditing, $validated): void {
                if ($isEditing) {
                    $category = $this->categoryService->findById($this->editingCategoryId);

                    if ($category === null) {
                        $this->closeModal();
                        $this->notifyError('Kategori tidak ditemukan.');

                        return;
                    }

                    $updated = $this->categoryService->update($category, $validated);
                    $this->closeModal();
                    $this->notifySuccess("Kategori '{$updated->name}' berhasil diperbarui.");

                    return;
                }

                $created = $this->categoryService->create($validated);
                $this->closeModal();
                $this->resetPage();
                $this->notifySuccess("Kategori '{$created->name}' berhasil ditambahkan.");
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Toggle active/inactive status of a category.
     */
    public function toggleStatus(int $categoryId): void
    {
        $this->ensurePermission(UserPermission::EditCategories);
        $this->clearFeedback();

        $category = $this->categoryService->findById($categoryId);

        if ($category === null) {
            $this->notifyError('Kategori tidak ditemukan.');

            return;
        }

        $this->executeSafely(
            function () use ($category): void {
                $updated = $this->categoryService->toggleStatus($category);
                $label = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

                $this->notifySuccess("Kategori '{$updated->name}' berhasil {$label}.");
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Permanently delete a category.
     */
    public function deleteCategory(int $categoryId): void
    {
        $this->ensurePermission(UserPermission::DeleteCategories);
        $this->clearFeedback();

        $category = $this->categoryService->findById($categoryId);

        if ($category === null) {
            $this->notifyError('Kategori tidak ditemukan.');

            return;
        }

        $this->executeSafely(
            function () use ($category): void {
                $deletedName = $category->name;
                $this->categoryService->delete($category);
                $this->notifySuccess("Kategori '{$deletedName}' berhasil dihapus.");
            },
            errorTitle: 'Gagal Menghapus',
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Determine whether any filter or sort is currently active.
     */
    public function hasActiveFilters(): bool
    {
        return trim($this->search) !== ''
            || $this->statusFilter !== ''
            || $this->sortBy !== ''
            || $this->sortDir !== '';
    }

    public function render(): View
    {
        $this->ensurePermission(UserPermission::ViewCategories);

        $currentUser = Auth::user();
        $perPage = in_array($this->perPage, [10, 15, 25, 50], true) ? $this->perPage : 15;

        $categories = $this->categoryService->paginate([
            'search' => $this->search,
            'status' => $this->statusFilter,
            'sort_by' => $this->sortBy,
            'sort_dir' => $this->sortDir,
        ], $perPage);

        return view('livewire.admin.categories', [
            'categories' => $categories,
            'stats' => $this->categoryService->getOverviewStats(),
            'hasActiveFilters' => $this->hasActiveFilters(),
            'canCreate' => $currentUser?->can(UserPermission::CreateCategories->value) ?? false,
            'canEdit' => $currentUser?->can(UserPermission::EditCategories->value) ?? false,
            'canDelete' => $currentUser?->can(UserPermission::DeleteCategories->value) ?? false,
        ]);
    }

    /**
     * Build validation rules for create and edit modes.
     *
     * @return array<string, mixed>
     */
    private function formRules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:100',
                Rule::unique('categories', 'name')->ignore($this->editingCategoryId),
            ],
            'slug' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('categories', 'slug')->ignore($this->editingCategoryId),
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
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
            'name.required' => 'Nama kategori wajib diisi.',
            'name.min' => 'Nama kategori minimal 2 karakter.',
            'name.max' => 'Nama kategori maksimal 100 karakter.',
            'name.unique' => 'Nama kategori tersebut sudah terdaftar.',
            'slug.required' => 'Slug kategori wajib diisi atau gunakan nama yang mengandung huruf/angka.',
            'slug.max' => 'Slug kategori maksimal 120 karakter.',
            'slug.regex' => 'Slug hanya boleh berisi huruf kecil, angka, dan tanda hubung.',
            'slug.unique' => 'Slug kategori tersebut sudah digunakan.',
            'description.max' => 'Deskripsi kategori maksimal 500 karakter.',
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
        $this->reset(['editingCategoryId', 'name', 'slug', 'description', 'slugManuallyEdited']);
        $this->is_active = true;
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
