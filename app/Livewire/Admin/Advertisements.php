<?php

namespace App\Livewire\Admin;

use App\Enums\AdPlacement;
use App\Enums\UserPermission;
use App\Livewire\Concerns\HandlesActionErrors;
use App\Models\Advertisement;
use App\Services\Advertisement\AdvertisementContract;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Throwable;

#[Layout('layouts.app')]
#[Title('Manajemen Iklan')]
class Advertisements extends Component
{
    use HandlesActionErrors, WithFileUploads, WithPagination;

    private const SORTABLE_COLUMNS = ['title', 'placement', 'is_active', 'priority', 'clicks_count', 'created_at'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'placement', except: '')]
    public string $placementFilter = '';

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(as: 'sort', except: '')]
    public string $sortBy = '';

    #[Url(as: 'dir', except: '')]
    public string $sortDir = '';

    #[Url(as: 'per_page', except: 15)]
    public int $perPage = 15;

    public bool $showFormModal = false;

    public ?int $editingAdId = null;

    public string $placement = 'banner';

    public string $title = '';

    public string $description = '';

    public string $sponsor_name = '';

    public string $badge_label = 'Iklan';

    public string $size_hint = '';

    public string $alt_text = '';

    public string $link_url = '';

    public string $cta_text = '';

    public bool $open_in_new_tab = true;

    public bool $is_sponsored = true;

    public bool $show_label = true;

    public bool $is_active = true;

    public int $priority = 1;

    public string $starts_at = '';

    public string $ends_at = '';

    public mixed $bannerFile = null;

    public ?string $currentBannerUrl = null;

    public bool $removeBanner = false;

    public bool $sizeHintManuallyEdited = false;

    public string $statusMessage = '';

    public string $errorMessage = '';

    private AdvertisementContract $advertisementService;

    /**
     * Inject the advertisement service contract on every Livewire request.
     */
    public function boot(AdvertisementContract $advertisementService): void
    {
        $this->advertisementService = $advertisementService;
    }

    /**
     * Authorize access to the advertisement management page.
     */
    public function mount(): void
    {
        $this->ensurePermission(UserPermission::ViewAds);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingPlacementFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPlacement(string $value): void
    {
        if (! $this->sizeHintManuallyEdited && in_array($value, AdPlacement::values(), true)) {
            $this->size_hint = AdPlacement::from($value)->defaultSizeHint();
        }
    }

    public function updatedSizeHint(): void
    {
        $trimmed = trim($this->size_hint);
        $defaultForPlacement = in_array($this->placement, AdPlacement::values(), true)
            ? AdPlacement::from($this->placement)->defaultSizeHint()
            : '';

        $this->sizeHintManuallyEdited = $trimmed !== '' && $trimmed !== $defaultForPlacement;
    }

    /**
     * Cycle table sorting through ascending, descending, and default (unsorted).
     */
    public function sortByColumn(string $column): void
    {
        $this->ensurePermission(UserPermission::ViewAds);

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

    /**
     * Reset all search, filter, and sort parameters.
     */
    public function resetFilters(): void
    {
        $this->ensurePermission(UserPermission::ViewAds);
        $this->reset(['search', 'placementFilter', 'statusFilter', 'sortBy', 'sortDir']);
        $this->resetPage();
    }

    /**
     * Open the modal to create a new advertisement, optionally pre-selecting a slot.
     */
    public function openCreateModal(?string $presetPlacement = null): void
    {
        $this->ensurePermission(UserPermission::CreateAds);
        $this->clearFeedback();
        $this->resetFormState();

        $placementEnum = ($presetPlacement !== null && in_array($presetPlacement, AdPlacement::values(), true))
            ? AdPlacement::from($presetPlacement)
            : AdPlacement::Banner;

        $this->placement = $placementEnum->value;
        $this->size_hint = $placementEnum->defaultSizeHint();
        $this->showFormModal = true;
    }

    /**
     * Open the modal populated with an existing advertisement.
     */
    public function openEditModal(int $id): void
    {
        $this->ensurePermission(UserPermission::EditAds);
        $this->clearFeedback();

        $ad = $this->advertisementService->findById($id);

        if ($ad === null) {
            $this->notifyError('Data iklan tidak ditemukan.');

            return;
        }

        $this->resetFormState();
        $this->editingAdId = $ad->id;
        $this->placement = $ad->placement->value;
        $this->title = $ad->title;
        $this->description = (string) ($ad->description ?? '');
        $this->sponsor_name = (string) ($ad->sponsor_name ?? '');
        $this->badge_label = (string) ($ad->badge_label ?? '');
        $defaultSizeHint = $ad->placement->defaultSizeHint();
        $savedSizeHint = trim((string) ($ad->size_hint ?? ''));
        $this->size_hint = $savedSizeHint !== '' ? $savedSizeHint : $defaultSizeHint;
        $this->alt_text = (string) ($ad->alt_text ?? '');
        $this->link_url = (string) ($ad->link_url ?? '');
        $this->cta_text = (string) ($ad->cta_text ?? '');
        $this->open_in_new_tab = $ad->open_in_new_tab;
        $this->is_sponsored = $ad->is_sponsored;
        $this->show_label = $ad->show_label;
        $this->is_active = $ad->is_active;
        $this->priority = $ad->priority;
        $this->starts_at = $ad->starts_at?->format('Y-m-d\TH:i') ?? '';
        $this->ends_at = $ad->ends_at?->format('Y-m-d\TH:i') ?? '';
        $this->currentBannerUrl = $ad->bannerUrl();
        $this->sizeHintManuallyEdited = $savedSizeHint !== '' && $savedSizeHint !== $defaultSizeHint;
        $this->showFormModal = true;
    }

    /**
     * Close the create/edit modal and reset temporary upload state.
     */
    public function closeModal(): void
    {
        $this->showFormModal = false;
        $this->resetFormState();
    }

    /**
     * Discard a pending temporary banner upload.
     */
    public function clearBannerUpload(): void
    {
        $this->bannerFile = null;
        $this->resetValidation('bannerFile');
    }

    /**
     * Mark the currently saved banner image for removal on save.
     */
    public function markRemoveBanner(): void
    {
        $this->ensurePermission(UserPermission::EditAds);
        $this->bannerFile = null;
        $this->currentBannerUrl = null;
        $this->removeBanner = true;
        $this->resetValidation('bannerFile');
    }

    /**
     * Validate and persist the advertisement record and optional banner upload.
     */
    public function save(): void
    {
        $isEditing = $this->editingAdId !== null;
        $this->ensurePermission($isEditing ? UserPermission::EditAds : UserPermission::CreateAds);
        $this->clearFeedback();

        $validated = $this->validate($this->formRules(), $this->formMessages());
        $banner = $this->bannerFile instanceof UploadedFile ? $this->bannerFile : null;
        $targetPlacement = AdPlacement::from($validated['placement']);

        if ($banner instanceof UploadedFile) {
            $realPath = $banner->getRealPath();
            $dimensions = (is_string($realPath) && is_file($realPath)) ? @getimagesize($realPath) : false;

            if ($dimensions !== false) {
                $dimensionError = $targetPlacement->validateBannerDimensions((int) $dimensions[0], (int) $dimensions[1]);

                if ($dimensionError !== null) {
                    $this->addError('bannerFile', $dimensionError);
                    $this->notifyError($dimensionError, 'Ukuran Banner Tidak Sesuai');

                    return;
                }
            }
        } elseif ($isEditing && ! $this->removeBanner) {
            $currentAd = $this->advertisementService->findById((int) $this->editingAdId);

            if ($currentAd !== null && $currentAd->placement !== $targetPlacement && $currentAd->hasBanner()) {
                $resolved = $this->advertisementService->resolveBannerImage($currentAd);
                $dimensions = ($resolved !== null) ? @getimagesize($resolved['path']) : false;

                if ($dimensions !== false) {
                    $dimensionError = $targetPlacement->validateBannerDimensions((int) $dimensions[0], (int) $dimensions[1]);

                    if ($dimensionError !== null) {
                        $message = $dimensionError.' Unggah banner baru sesuai ukuran atau hapus banner lama terlebih dahulu.';
                        $this->addError('bannerFile', $message);
                        $this->notifyError($message, 'Ukuran Banner Tidak Sesuai');

                        return;
                    }
                }
            }
        }

        $payload = [
            'placement' => $validated['placement'],
            'title' => $validated['title'],
            'description' => $validated['description'],
            'sponsor_name' => $validated['sponsor_name'],
            'badge_label' => $validated['badge_label'],
            'size_hint' => $validated['size_hint'],
            'alt_text' => $validated['alt_text'],
            'link_url' => $validated['link_url'],
            'cta_text' => $validated['cta_text'],
            'open_in_new_tab' => (bool) $validated['open_in_new_tab'],
            'is_sponsored' => (bool) $validated['is_sponsored'],
            'show_label' => (bool) $validated['show_label'],
            'is_active' => (bool) $validated['is_active'],
            'priority' => (int) $validated['priority'],
            'starts_at' => $validated['starts_at'] !== '' ? $validated['starts_at'] : null,
            'ends_at' => $validated['ends_at'] !== '' ? $validated['ends_at'] : null,
        ];

        $this->executeSafely(
            function () use ($isEditing, $payload, $banner): void {
                if ($isEditing) {
                    $ad = $this->advertisementService->findById((int) $this->editingAdId);

                    if ($ad === null) {
                        $this->notifyError('Data iklan tidak ditemukan.');
                        $this->closeModal();

                        return;
                    }

                    $this->advertisementService->update($ad, $payload, $banner, $this->removeBanner);
                    $this->notifySuccess('Iklan berhasil diperbarui.');
                } else {
                    $this->advertisementService->create($payload, $banner);
                    $this->notifySuccess('Iklan baru berhasil ditambahkan.');
                }

                $this->closeModal();
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Toggle an advertisement between visible (active) and hidden (inactive).
     */
    public function toggleStatus(int $id): void
    {
        $this->ensurePermission(UserPermission::EditAds);
        $this->clearFeedback();

        $this->executeSafely(
            function () use ($id): void {
                $ad = $this->advertisementService->findById($id);

                if ($ad === null) {
                    $this->notifyError('Data iklan tidak ditemukan.');

                    return;
                }

                $updated = $this->advertisementService->toggleStatus($ad);
                $label = $updated->is_active ? 'ditampilkan di halaman utama' : 'disembunyikan dari halaman utama';
                $this->notifySuccess("Iklan \"{$updated->title}\" berhasil {$label}.");
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Delete an advertisement and clean up its banner image.
     */
    public function deleteAdvertisement(int $id): void
    {
        $this->ensurePermission(UserPermission::DeleteAds);
        $this->clearFeedback();

        $this->executeSafely(
            function () use ($id): void {
                $ad = $this->advertisementService->findById($id);

                if ($ad === null) {
                    $this->notifyError('Data iklan tidak ditemukan.');

                    return;
                }

                $title = $ad->title;
                $this->advertisementService->delete($ad);
                $this->notifySuccess("Iklan \"{$title}\" berhasil dihapus.");
            },
            onError: fn (string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Safely generate a temporary preview URL for an uploaded banner image.
     */
    public function temporaryBannerPreviewUrl(): ?string
    {
        if (! $this->bannerFile instanceof UploadedFile) {
            return null;
        }

        try {
            if (method_exists($this->bannerFile, 'isPreviewable') && ! $this->bannerFile->isPreviewable()) {
                return null;
            }

            return $this->bannerFile->temporaryUrl();
        } catch (Throwable) {
            return null;
        }
    }

    public function render(): View
    {
        $this->ensurePermission(UserPermission::ViewAds);

        $user = Auth::user();
        $canCreate = $user?->can(UserPermission::CreateAds->value) ?? false;
        $canEdit = $user?->can(UserPermission::EditAds->value) ?? false;
        $canDelete = $user?->can(UserPermission::DeleteAds->value) ?? false;

        $advertisements = $this->advertisementService->paginate([
            'search' => $this->search,
            'placement' => $this->placementFilter,
            'status' => $this->statusFilter,
            'sort_by' => $this->sortBy,
            'sort_dir' => $this->sortDir,
        ], $this->perPage);

        $selectedPlacement = in_array($this->placement, AdPlacement::values(), true)
            ? AdPlacement::from($this->placement)
            : AdPlacement::Banner;

        $hasActiveFilters = trim($this->search) !== ''
            || $this->placementFilter !== ''
            || $this->statusFilter !== ''
            || $this->sortBy !== '';

        return view('livewire.admin.advertisements', [
            'advertisements' => $advertisements,
            'stats' => $this->advertisementService->getOverviewStats(),
            'placementSummary' => $this->advertisementService->getPlacementSummary(),
            'placements' => AdPlacement::cases(),
            'selectedPlacement' => $selectedPlacement,
            'bannerPreviewUrl' => $this->temporaryBannerPreviewUrl() ?? $this->currentBannerUrl,
            'hasActiveFilters' => $hasActiveFilters,
            'canCreate' => $canCreate,
            'canEdit' => $canEdit,
            'canDelete' => $canDelete,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formRules(): array
    {
        return [
            'placement' => ['required', 'string', Rule::in(AdPlacement::values())],
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:300'],
            'sponsor_name' => ['nullable', 'string', 'max:120'],
            'badge_label' => ['nullable', 'string', 'max:40'],
            'size_hint' => ['nullable', 'string', 'max:60'],
            'alt_text' => ['nullable', 'string', 'max:180'],
            'link_url' => ['nullable', 'url:http,https', 'max:500'],
            'cta_text' => ['nullable', 'string', 'max:60'],
            'open_in_new_tab' => ['boolean'],
            'is_sponsored' => ['boolean'],
            'show_label' => ['boolean'],
            'is_active' => ['boolean'],
            'priority' => ['integer', 'min:0', 'max:65535'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'bannerFile' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function formMessages(): array
    {
        return [
            'placement.required' => 'Posisi iklan wajib dipilih.',
            'placement.in' => 'Posisi iklan tidak valid.',
            'title.required' => 'Judul / label iklan wajib diisi.',
            'title.min' => 'Judul / label iklan minimal 2 karakter.',
            'title.max' => 'Judul / label iklan maksimal 120 karakter.',
            'description.max' => 'Deskripsi maksimal 300 karakter.',
            'sponsor_name.max' => 'Nama sponsor maksimal 120 karakter.',
            'badge_label.max' => 'Label badge maksimal 40 karakter.',
            'size_hint.max' => 'Info ukuran maksimal 60 karakter.',
            'alt_text.max' => 'Alt text gambar maksimal 180 karakter.',
            'link_url.url' => 'Tautan iklan harus diawali dengan http:// atau https:// dan valid.',
            'link_url.max' => 'Tautan iklan maksimal 500 karakter.',
            'cta_text.max' => 'Teks CTA maksimal 60 karakter.',
            'priority.integer' => 'Prioritas harus berupa angka bulat.',
            'priority.min' => 'Prioritas minimal 0.',
            'priority.max' => 'Prioritas maksimal 65535.',
            'starts_at.date' => 'Tanggal mulai tayang tidak valid.',
            'ends_at.date' => 'Tanggal berakhir tayang tidak valid.',
            'ends_at.after_or_equal' => 'Tanggal berakhir tayang harus sama atau setelah tanggal mulai.',
            'bannerFile.image' => 'Banner harus berupa berkas gambar yang valid.',
            'bannerFile.mimes' => 'Banner harus berformat PNG, JPG, JPEG, atau WEBP.',
            'bannerFile.max' => 'Ukuran banner maksimal 2 MB.',
        ];
    }

    private function resetFormState(): void
    {
        $this->editingAdId = null;
        $this->placement = AdPlacement::Banner->value;
        $this->title = '';
        $this->description = '';
        $this->sponsor_name = '';
        $this->badge_label = 'Iklan';
        $this->size_hint = AdPlacement::Banner->defaultSizeHint();
        $this->alt_text = '';
        $this->link_url = '';
        $this->cta_text = '';
        $this->open_in_new_tab = true;
        $this->is_sponsored = true;
        $this->show_label = true;
        $this->is_active = true;
        $this->priority = 1;
        $this->starts_at = '';
        $this->ends_at = '';
        $this->bannerFile = null;
        $this->currentBannerUrl = null;
        $this->removeBanner = false;
        $this->sizeHintManuallyEdited = false;
        $this->resetValidation();
    }

    private function ensurePermission(UserPermission $permission): void
    {
        $user = Auth::user();

        abort_unless($user !== null && $user->can($permission->value), 403);
    }

    private function clearFeedback(): void
    {
        $this->statusMessage = '';
        $this->errorMessage = '';
    }

    private function notifySuccess(string $message, string $title = 'Berhasil'): void
    {
        $this->statusMessage = $message;
        $this->dispatch('swal-notify', icon: 'success', title: $title, text: $message);
    }

    private function notifyError(string $message, string $title = 'Gagal'): void
    {
        $this->errorMessage = $message;
        $this->dispatch('swal-notify', icon: 'error', title: $title, text: $message);
    }
}
