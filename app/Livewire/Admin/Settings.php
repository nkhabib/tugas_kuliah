<?php

namespace App\Livewire\Admin;

use App\Enums\UserPermission;
use App\Livewire\Concerns\HandlesActionErrors;
use App\Models\SiteSetting;
use App\Services\SiteSetting\SiteSettingContract;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('layouts.app')]
#[Title('Konfigurasi Website')]
class Settings extends Component
{
    use HandlesActionErrors, WithFileUploads;

    private const VALID_TABS = ['branding', 'contact', 'footer', 'seo'];

    private const TAB_FIELDS = [
        'branding' => ['site_name', 'tagline', 'description', 'logoFile', 'logoDarkFile', 'iconFile'],
        'contact' => ['contact_email', 'contact_phone', 'whatsapp_number', 'operational_hours', 'address', 'maps_url'],
        'footer' => ['footer_text', 'copyright_text', 'social_facebook', 'social_instagram', 'social_x', 'social_youtube', 'social_tiktok', 'social_linkedin'],
        'seo' => ['meta_title', 'meta_description', 'meta_keywords'],
    ];

    #[Url(as: 'tab', except: 'branding')]
    public string $activeTab = 'branding';

    // Identity & Branding
    public string $site_name = '';

    public string $tagline = '';

    public string $description = '';

    public mixed $logoFile = null;

    public mixed $logoDarkFile = null;

    public mixed $iconFile = null;

    public ?string $currentLogoUrl = null;

    public ?string $currentLogoDarkUrl = null;

    public ?string $currentIconUrl = null;

    // Contact & Address
    public string $contact_email = '';

    public string $contact_phone = '';

    public string $whatsapp_number = '';

    public string $operational_hours = '';

    public string $address = '';

    public string $maps_url = '';

    // Footer & Social Media
    public string $footer_text = '';

    public string $copyright_text = '';

    public string $social_facebook = '';

    public string $social_instagram = '';

    public string $social_x = '';

    public string $social_youtube = '';

    public string $social_tiktok = '';

    public string $social_linkedin = '';

    // Basic SEO
    public string $meta_title = '';

    public string $meta_description = '';

    public string $meta_keywords = '';

    public string $statusMessage = '';

    public string $errorMessage = '';

    private SiteSettingContract $siteSettingService;

    /**
     * Inject the site setting service contract on every Livewire request.
     */
    public function boot(SiteSettingContract $siteSettingService): void
    {
        $this->siteSettingService = $siteSettingService;
    }

    /**
     * Authorize access and populate form state from stored settings.
     */
    public function mount(): void
    {
        $this->ensurePermission(UserPermission::ViewSettings);

        if (! in_array($this->activeTab, self::VALID_TABS, true)) {
            $this->activeTab = 'branding';
        }

        $this->hydrateFromSetting($this->siteSettingService->get());
    }

    /**
     * Switch the active settings section tab.
     */
    public function switchTab(string $tab): void
    {
        $this->ensurePermission(UserPermission::ViewSettings);

        if (in_array($tab, self::VALID_TABS, true)) {
            $this->activeTab = $tab;
        }
    }

    /**
     * Discard a pending temporary file upload before saving.
     */
    public function clearUpload(string $field): void
    {
        $this->ensurePermission(UserPermission::EditSettings);

        if (! in_array($field, ['logoFile', 'logoDarkFile', 'iconFile'], true)) {
            return;
        }

        $this->{$field} = null;
        $this->resetValidation($field);
    }

    /**
     * Remove a previously saved branding asset from storage.
     */
    public function removeAsset(string $asset): void
    {
        $this->ensurePermission(UserPermission::EditSettings);
        $this->clearFeedback();

        if (! in_array($asset, ['logo', 'logo_dark', 'icon'], true)) {
            $this->notifyError('Jenis aset tidak valid.');

            return;
        }

        $this->executeSafely(
            function () use ($asset): void {
                $setting = $this->siteSettingService->removeAsset($asset);
                $this->hydrateAssetUrls($setting);

                $label = match ($asset) {
                    'logo' => 'Logo utama',
                    'logo_dark' => 'Logo mode gelap',
                    'icon' => 'Icon / favicon',
                };

                $this->notifySuccess("{$label} berhasil dihapus.");
            },
            onError: fn(string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Validate and save all website configuration fields and uploaded assets.
     */
    public function save(): void
    {
        $this->ensurePermission(UserPermission::EditSettings);
        $this->clearFeedback();

        try {
            $validated = $this->validate(
                $this->formRules(),
                $this->formMessages(),
            );
        } catch (ValidationException $exception) {
            $this->switchToFirstErrorTab(array_keys($exception->errors()));

            throw $exception;
        }

        $uploads = [
            'logo' => $this->logoFile instanceof UploadedFile ? $this->logoFile : null,
            'logo_dark' => $this->logoDarkFile instanceof UploadedFile ? $this->logoDarkFile : null,
            'icon' => $this->iconFile instanceof UploadedFile ? $this->iconFile : null,
        ];

        $this->executeSafely(
            function () use ($validated, $uploads): void {
                $setting = $this->siteSettingService->update([
                    'site_name' => $validated['site_name'],
                    'tagline' => $validated['tagline'],
                    'description' => $validated['description'],
                    'contact_email' => $validated['contact_email'],
                    'contact_phone' => $validated['contact_phone'],
                    'whatsapp_number' => $validated['whatsapp_number'],
                    'operational_hours' => $validated['operational_hours'],
                    'address' => $validated['address'],
                    'maps_url' => $validated['maps_url'],
                    'footer_text' => $validated['footer_text'],
                    'copyright_text' => $validated['copyright_text'],
                    'social_facebook' => $validated['social_facebook'],
                    'social_instagram' => $validated['social_instagram'],
                    'social_x' => $validated['social_x'],
                    'social_youtube' => $validated['social_youtube'],
                    'social_tiktok' => $validated['social_tiktok'],
                    'social_linkedin' => $validated['social_linkedin'],
                    'meta_title' => $validated['meta_title'],
                    'meta_description' => $validated['meta_description'],
                    'meta_keywords' => $validated['meta_keywords'],
                ], $uploads);

                $this->reset(['logoFile', 'logoDarkFile', 'iconFile']);
                $this->hydrateFromSetting($setting);
                $this->notifySuccess('Konfigurasi website berhasil disimpan.');
            },
            onError: fn(string $message, string $title) => $this->notifyError($message, $title),
            source: __METHOD__,
        );
    }

    /**
     * Check whether a tab currently contains any validation error.
     */
    public function hasTabError(string $tab): bool
    {
        $fields = self::TAB_FIELDS[$tab] ?? [];
        $errorBag = $this->getErrorBag();

        foreach ($fields as $field) {
            if ($errorBag->has($field)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Safely generate a temporary preview URL for an uploaded file.
     */
    public function temporaryPreviewUrl(mixed $file): ?string
    {
        if (! $file instanceof UploadedFile) {
            return null;
        }

        try {
            if (method_exists($file, 'isPreviewable') && ! $file->isPreviewable()) {
                return null;
            }

            return $file->temporaryUrl();
        } catch (Throwable) {
            return null;
        }
    }

    public function render(): View
    {
        $this->ensurePermission(UserPermission::ViewSettings);

        $currentUser = Auth::user();
        $canEdit = $currentUser?->can(UserPermission::EditSettings->value) ?? false;

        $logoPreview = $this->temporaryPreviewUrl($this->logoFile) ?? $this->currentLogoUrl;
        $logoDarkPreview = $this->temporaryPreviewUrl($this->logoDarkFile) ?? $this->currentLogoDarkUrl;
        $iconPreview = $this->temporaryPreviewUrl($this->iconFile) ?? $this->currentIconUrl;

        $resolvedCopyright = trim($this->copyright_text) !== ''
            ? str_replace('{year}', (string) now()->year, trim($this->copyright_text))
            : '© '.now()->year.' '.(trim($this->site_name) !== '' ? trim($this->site_name) : 'Portal Editorial').'.';

        $activeSocialCount = collect([
            $this->social_facebook,
            $this->social_instagram,
            $this->social_x,
            $this->social_youtube,
            $this->social_tiktok,
            $this->social_linkedin,
        ])->filter(fn (string $url): bool => trim($url) !== '')->count();

        $setting = $this->siteSettingService->get();

        return view('livewire.admin.settings', [
            'canEdit' => $canEdit,
            'logoPreview' => $logoPreview,
            'logoDarkPreview' => $logoDarkPreview,
            'iconPreview' => $iconPreview,
            'resolvedCopyright' => $resolvedCopyright,
            'activeSocialCount' => $activeSocialCount,
            'previewInitials' => $this->previewInitials(),
            'lastUpdatedAt' => $setting->updated_at,
        ]);
    }

    /**
     * Build validation rules for website settings and file uploads.
     *
     * @return array<string, mixed>
     */
    private function formRules(): array
    {
        return [
            'site_name' => ['required', 'string', 'min:2', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:1000'],
            'logoFile' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'logoDarkFile' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'iconFile' => [
                'nullable',
                'file',
                'mimes:png,ico,webp,jpg,jpeg',
                'mimetypes:image/png,image/x-icon,image/vnd.microsoft.icon,image/webp,image/jpeg',
                'max:1024',
            ],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'whatsapp_number' => ['nullable', 'string', 'max:40'],
            'operational_hours' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:600'],
            'maps_url' => ['nullable', 'url:http,https', 'max:500'],
            'footer_text' => ['nullable', 'string', 'max:1000'],
            'copyright_text' => ['nullable', 'string', 'max:200'],
            'social_facebook' => ['nullable', 'url:http,https', 'max:255'],
            'social_instagram' => ['nullable', 'url:http,https', 'max:255'],
            'social_x' => ['nullable', 'url:http,https', 'max:255'],
            'social_youtube' => ['nullable', 'url:http,https', 'max:255'],
            'social_tiktok' => ['nullable', 'url:http,https', 'max:255'],
            'social_linkedin' => ['nullable', 'url:http,https', 'max:255'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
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
            'site_name.required' => 'Nama website wajib diisi.',
            'site_name.min' => 'Nama website minimal 2 karakter.',
            'site_name.max' => 'Nama website maksimal 120 karakter.',
            'tagline.max' => 'Tagline maksimal 200 karakter.',
            'description.max' => 'Deskripsi website maksimal 1000 karakter.',
            'logoFile.image' => 'Logo utama harus berupa berkas gambar yang valid.',
            'logoFile.mimes' => 'Logo utama harus berformat PNG, JPG, JPEG, atau WEBP.',
            'logoFile.max' => 'Ukuran logo utama maksimal 2 MB.',
            'logoDarkFile.image' => 'Logo mode gelap harus berupa berkas gambar yang valid.',
            'logoDarkFile.mimes' => 'Logo mode gelap harus berformat PNG, JPG, JPEG, atau WEBP.',
            'logoDarkFile.max' => 'Ukuran logo mode gelap maksimal 2 MB.',
            'iconFile.file' => 'Icon / favicon tidak valid.',
            'iconFile.mimes' => 'Icon / favicon harus berformat PNG, ICO, WEBP, JPG, atau JPEG.',
            'iconFile.mimetypes' => 'Tipe berkas icon / favicon harus berupa gambar atau ikon yang valid.',
            'iconFile.max' => 'Ukuran icon / favicon maksimal 1 MB.',
            'contact_email.email' => 'Format email kontak tidak valid.',
            'contact_email.max' => 'Email kontak maksimal 150 karakter.',
            'contact_phone.max' => 'Nomor telepon maksimal 40 karakter.',
            'whatsapp_number.max' => 'Nomor WhatsApp maksimal 40 karakter.',
            'operational_hours.max' => 'Jam operasional maksimal 150 karakter.',
            'address.max' => 'Alamat maksimal 600 karakter.',
            'maps_url.url' => 'Tautan Google Maps harus berupa URL valid (diawali http:// atau https://).',
            'maps_url.max' => 'Tautan Google Maps maksimal 500 karakter.',
            'footer_text.max' => 'Teks footer maksimal 1000 karakter.',
            'copyright_text.max' => 'Teks hak cipta maksimal 200 karakter.',
            'social_facebook.url' => 'Tautan Facebook harus berupa URL valid (diawali http:// atau https://).',
            'social_instagram.url' => 'Tautan Instagram harus berupa URL valid (diawali http:// atau https://).',
            'social_x.url' => 'Tautan X (Twitter) harus berupa URL valid (diawali http:// atau https://).',
            'social_youtube.url' => 'Tautan YouTube harus berupa URL valid (diawali http:// atau https://).',
            'social_tiktok.url' => 'Tautan TikTok harus berupa URL valid (diawali http:// atau https://).',
            'social_linkedin.url' => 'Tautan LinkedIn harus berupa URL valid (diawali http:// atau https://).',
            'meta_title.max' => 'Meta title maksimal 160 karakter.',
            'meta_description.max' => 'Meta description maksimal 320 karakter.',
            'meta_keywords.max' => 'Meta keywords maksimal 255 karakter.',
        ];
    }

    /**
     * Populate form properties from a SiteSetting instance.
     */
    private function hydrateFromSetting(SiteSetting $setting): void
    {
        $this->site_name = (string) ($setting->site_name ?? '');
        $this->tagline = (string) ($setting->tagline ?? '');
        $this->description = (string) ($setting->description ?? '');
        $this->contact_email = (string) ($setting->contact_email ?? '');
        $this->contact_phone = (string) ($setting->contact_phone ?? '');
        $this->whatsapp_number = (string) ($setting->whatsapp_number ?? '');
        $this->operational_hours = (string) ($setting->operational_hours ?? '');
        $this->address = (string) ($setting->address ?? '');
        $this->maps_url = (string) ($setting->maps_url ?? '');
        $this->footer_text = (string) ($setting->footer_text ?? '');
        $this->copyright_text = (string) ($setting->copyright_text ?? '');
        $this->social_facebook = (string) ($setting->social_facebook ?? '');
        $this->social_instagram = (string) ($setting->social_instagram ?? '');
        $this->social_x = (string) ($setting->social_x ?? '');
        $this->social_youtube = (string) ($setting->social_youtube ?? '');
        $this->social_tiktok = (string) ($setting->social_tiktok ?? '');
        $this->social_linkedin = (string) ($setting->social_linkedin ?? '');
        $this->meta_title = (string) ($setting->meta_title ?? '');
        $this->meta_description = (string) ($setting->meta_description ?? '');
        $this->meta_keywords = (string) ($setting->meta_keywords ?? '');

        $this->hydrateAssetUrls($setting);
    }

    /**
     * Sync stored public asset URLs.
     */
    private function hydrateAssetUrls(SiteSetting $setting): void
    {
        $this->currentLogoUrl = $setting->logoUrl();
        $this->currentLogoDarkUrl = $setting->logoDarkUrl();
        $this->currentIconUrl = $setting->iconUrl();
    }

    /**
     * Compute short initials for the live header preview fallback.
     */
    private function previewInitials(): string
    {
        $temp = new SiteSetting(['site_name' => $this->site_name]);

        return $temp->initials();
    }

    /**
     * Automatically focus the first tab that contains a validation error.
     *
     * @param  list<string>  $errorKeys
     */
    private function switchToFirstErrorTab(array $errorKeys): void
    {
        foreach (self::TAB_FIELDS as $tab => $fields) {
            if (array_intersect($errorKeys, $fields) !== []) {
                $this->activeTab = $tab;

                return;
            }
        }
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
     * Clear status and error feedback banners.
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
