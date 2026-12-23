<?php

namespace App\Livewire\Admin\Articles\Concerns;

use App\Enums\UserPermission;
use App\Models\Article;
use App\Models\Category;
use App\Services\Article\ArticleContract;
use App\Services\Article\ArticleServices;
use App\Support\ErrorLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Throwable;

trait ManagesArticleForm
{
    // Core content
    public string $title = '';

    public string $slug = '';

    public bool $slugManuallyEdited = false;

    public string $excerpt = '';

    public string $content = '';

    public string $editorTab = 'visual';

    // Categories (many-to-many)
    /** @var list<string> */
    public array $selectedCategoryIds = [];

    public string $categorySearch = '';

    // Cover image
    public mixed $featuredImage = null;

    public bool $removeExistingCover = false;

    public string $featuredImageAlt = '';

    public string $featuredImageCaption = '';

    // Metadata & settings
    public string $tagInput = '';

    /** @var list<string> */
    public array $tags = [];

    public bool $isFeatured = false;

    public bool $allowComments = true;

    // Basic SEO
    public string $metaTitle = '';

    public string $metaDescription = '';

    // Inline content image modal
    public bool $showInlineImageModal = false;

    public mixed $inlineImageFile = null;

    public string $inlineImageAlt = '';

    /** @var list<string> Newly uploaded inline images in the current editing session. */
    public array $uploadedInlineImages = [];

    // Feedback
    public string $statusMessage = '';

    public string $errorMessage = '';

    protected ArticleContract $articleService;

    /**
     * Authorize the current form action in the concrete component.
     */
    abstract protected function authorizeFormAction(): void;

    /**
     * Automatically sync slug from title unless manually overridden.
     */
    public function updatedTitle(string $value): void
    {
        if (! $this->slugManuallyEdited) {
            $this->slug = Str::slug($value);
        }
    }

    /**
     * Mark slug as manually customized and normalize it.
     */
    public function updatedSlug(string $value): void
    {
        $normalized = Str::slug($value);

        if ($normalized === '' && trim($this->title) !== '') {
            $this->slugManuallyEdited = false;
            $this->slug = Str::slug($this->title);

            return;
        }

        $this->slugManuallyEdited = true;
        $this->slug = $normalized;
    }

    /**
     * Restore automatic slug generation from the current title.
     */
    public function resetAutoSlug(): void
    {
        $this->slugManuallyEdited = false;
        $this->slug = Str::slug($this->title);
        $this->resetValidation('slug');
    }

    /**
     * Switch the article body editor between visual, markdown, and safe preview modes.
     */
    public function switchEditorTab(string $tab): void
    {
        if (in_array($tab, ['visual', 'markdown', 'preview'], true)) {
            $this->editorTab = $tab;
        }
    }

    /**
     * Select all currently visible active categories.
     */
    public function selectAllVisibleCategories(): void
    {
        $this->authorizeFormAction();

        $visibleIds = $this->filteredCategories()
            ->pluck('id')
            ->map(static fn (int $id): string => (string) $id)
            ->all();

        $this->selectedCategoryIds = array_values(array_unique(array_merge($this->selectedCategoryIds, $visibleIds)));
        $this->resetValidation('selectedCategoryIds');
    }

    /**
     * Clear all selected categories.
     */
    public function clearSelectedCategories(): void
    {
        $this->authorizeFormAction();

        $this->selectedCategoryIds = [];
    }

    /**
     * Add one or more comma-separated tags from the tag input field.
     */
    public function addTag(): void
    {
        $this->authorizeFormAction();

        $raw = trim($this->tagInput);

        if ($raw === '') {
            return;
        }

        $existingLower = array_map(static fn (string $tag): string => Str::lower($tag), $this->tags);
        $pieces = explode(',', $raw);
        $limitReached = false;

        foreach ($pieces as $piece) {
            $clean = trim((string) preg_replace('/\s+/u', ' ', $piece));

            if ($clean === '') {
                continue;
            }

            if (count($this->tags) >= ArticleServices::MAX_TAGS) {
                $limitReached = true;
                break;
            }

            $clean = mb_substr($clean, 0, ArticleServices::MAX_TAG_LENGTH);
            $key = Str::lower($clean);

            if (in_array($key, $existingLower, true)) {
                continue;
            }

            $this->tags[] = $clean;
            $existingLower[] = $key;
        }

        $this->tagInput = '';

        if ($limitReached) {
            $this->addError('tagInput', 'Maksimal '.ArticleServices::MAX_TAGS.' tag per artikel.');
        } else {
            $this->resetValidation('tagInput');
        }
    }

    /**
     * Remove a tag by its index.
     */
    public function removeTag(int $index): void
    {
        $this->authorizeFormAction();

        if (! array_key_exists($index, $this->tags)) {
            return;
        }

        unset($this->tags[$index]);
        $this->tags = array_values($this->tags);
        $this->resetValidation('tagInput');
    }

    /**
     * Clear the currently selected temporary cover image or mark the existing cover for removal.
     */
    public function removeFeaturedImage(): void
    {
        $this->authorizeFormAction();

        if ($this->featuredImage !== null) {
            $this->featuredImage = null;
            $this->resetValidation('featuredImage');

            return;
        }

        $this->removeExistingCover = true;
    }

    /**
     * Restore keeping the previously saved cover image during edit.
     */
    public function keepExistingCover(): void
    {
        $this->authorizeFormAction();

        $this->removeExistingCover = false;
    }

    /**
     * Open the modal for safely uploading and inserting an inline content image.
     */
    public function openInlineImageModal(): void
    {
        $this->authorizeFormAction();

        $this->inlineImageFile = null;
        $this->inlineImageAlt = '';
        $this->resetValidation(['inlineImageFile', 'inlineImageAlt']);
        $this->showInlineImageModal = true;
    }

    /**
     * Close the inline image insertion modal and discard any pending upload.
     */
    public function closeInlineImageModal(): void
    {
        $this->showInlineImageModal = false;
        $this->inlineImageFile = null;
        $this->inlineImageAlt = '';
        $this->resetValidation(['inlineImageFile', 'inlineImageAlt']);
    }

    /**
     * Validate and store an inline image on filesystem storage, then insert its Markdown reference into content.
     */
    public function insertInlineImage(): void
    {
        $this->authorizeFormAction();

        $validated = $this->validate(
            [
                'inlineImageFile' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
                'inlineImageAlt' => ['nullable', 'string', 'max:160'],
            ],
            [
                'inlineImageFile.required' => 'Pilih berkas gambar terlebih dahulu.',
                'inlineImageFile.image' => 'Berkas harus berupa gambar yang valid.',
                'inlineImageFile.mimes' => 'Format gambar harus PNG, JPG, JPEG, atau WEBP.',
                'inlineImageFile.max' => 'Ukuran gambar maksimal 2 MB.',
                'inlineImageAlt.max' => 'Teks alternatif maksimal 160 karakter.',
            ],
        );

        /** @var UploadedFile $file */
        $file = $this->inlineImageFile;

        $stored = ErrorLogger::run(
            callback: fn (): array => $this->articleService->storeInlineImage($file),
            onDomainError: function (InvalidArgumentException $exception): null {
                $this->addError('inlineImageFile', $exception->getMessage());

                return null;
            },
            onError: function (): null {
                $this->addError('inlineImageFile', 'Terjadi kesalahan sistem saat mengunggah gambar. Silakan coba lagi.');

                return null;
            },
            function: __METHOD__,
        );

        if ($stored === null) {
            return;
        }

        // Sanitize alt text so special Markdown characters and extra whitespace cannot break syntax.
        $rawAlt = trim((string) ($validated['inlineImageAlt'] ?? ''));
        $safeAlt = trim((string) preg_replace('/[\[\]\(\)\r\n\s]+/u', ' ', $rawAlt));
        $safeAlt = $safeAlt !== '' ? $safeAlt : 'Gambar artikel';

        $markdown = "![{$safeAlt}]({$stored['url']})";

        $this->uploadedInlineImages[] = $stored['filename'];
        $this->closeInlineImageModal();
        $this->dispatch(
            'article-insert-markdown',
            markdown: $markdown,
            url: $stored['url'],
            alt: $safeAlt,
            filename: $stored['filename'],
        );
        $this->dispatch('swal-notify', icon: 'success', title: 'Gambar Disisipkan', text: 'Gambar disimpan aman di storage server dan langsung tampil di editor.');
    }

    /**
     * Immediately delete an inline image uploaded in the current session (never foreign or still-saved files).
     */
    public function removeInlineImage(string $filename): void
    {
        $this->authorizeFormAction();

        if (preg_match(Article::INLINE_FILENAME_PATTERN, $filename) !== 1) {
            return;
        }

        $escapedFilename = preg_quote($filename, '/');
        $cleaned = (string) preg_replace(
            '/!\[[^\]]*\]\(\/khabib\/article-media\/'.$escapedFilename.'\)\s*/',
            '',
            $this->content,
        );
        $this->content = trim((string) preg_replace('/\n{3,}/', "\n\n", $cleaned));

        if (! in_array($filename, $this->uploadedInlineImages, true)) {
            $this->dispatch('swal-notify', icon: 'info', title: 'Gambar Dihapus dari Editor', text: 'Gambar lama akan dihapus dari server setelah perubahan disimpan.');

            return;
        }

        $this->articleService->deleteInlineImages([$filename]);

        $this->uploadedInlineImages = array_values(array_filter(
            $this->uploadedInlineImages,
            static fn (string $item): bool => $item !== $filename,
        ));

        $this->dispatch('swal-notify', icon: 'info', title: 'Gambar Dihapus', text: 'Gambar dihapus dari editor dan dari penyimpanan server.');
    }

    /**
     * Safely generate a temporary preview URL for the selected cover image.
     */
    public function featuredImagePreviewUrl(): ?string
    {
        return $this->safeTemporaryPreviewUrl($this->featuredImage);
    }

    /**
     * Safely generate a temporary preview URL for the selected inline image upload.
     */
    public function inlineImagePreviewUrl(): ?string
    {
        return $this->safeTemporaryPreviewUrl($this->inlineImageFile);
    }

    /**
     * Render sanitized Markdown preview for the article body.
     */
    public function previewHtml(): string
    {
        return Article::renderSafeMarkdown($this->content);
    }

    /**
     * Build normalized view data shared by both Create and Edit article forms.
     *
     * @return array<string, mixed>
     */
    protected function buildSharedFormViewData(?int $ignoreSlugId = null, ?string $existingCoverUrl = null): array
    {
        $allCategories = $this->articleService->getActiveCategories();
        $filteredCategories = $this->filteredCategories($allCategories);

        $wordCount = Article::countWords($this->content);
        $readingTime = Article::estimateReadingTime($this->content);
        $slugAvailable = $this->slug !== '' ? $this->articleService->isSlugAvailable($this->slug, $ignoreSlugId) : null;

        $effectiveCoverPreview = $this->featuredImagePreviewUrl()
            ?? (! $this->removeExistingCover ? $existingCoverUrl : null);

        $readinessItems = $this->buildReadinessChecklist($wordCount, $slugAvailable, $effectiveCoverPreview !== null);
        $completedChecks = collect($readinessItems)->where('done', true)->count();
        $readinessPercent = (int) round(($completedChecks / max(1, count($readinessItems))) * 100);

        $seoTitlePreview = trim($this->metaTitle) !== ''
            ? trim($this->metaTitle)
            : (trim($this->title) !== '' ? trim($this->title) : 'Judul Artikel Anda');

        $seoDescriptionPreview = trim($this->metaDescription) !== ''
            ? trim($this->metaDescription)
            : (trim($this->excerpt) !== ''
                ? Str::limit(trim($this->excerpt), 160)
                : (trim($this->content) !== ''
                    ? Str::limit(trim((string) preg_replace('/[#*_`~>\[\]\(\)!]+/', ' ', strip_tags($this->content))), 160)
                    : 'Ringkasan atau deskripsi artikel akan tampil di hasil pencarian di sini.'));

        return [
            'allCategoriesCount' => $allCategories->count(),
            'categories' => $filteredCategories,
            'wordCount' => $wordCount,
            'readingTime' => $readingTime,
            'slugAvailable' => $slugAvailable,
            'imagePreviewUrl' => $effectiveCoverPreview,
            'hasExistingCover' => $existingCoverUrl !== null && ! $this->removeExistingCover,
            'inlineImagePreviewUrl' => $this->inlineImagePreviewUrl(),
            'previewHtml' => $this->editorTab === 'preview' ? $this->previewHtml() : '',
            'readinessItems' => $readinessItems,
            'completedChecks' => $completedChecks,
            'readinessPercent' => $readinessPercent,
            'seoTitlePreview' => $seoTitlePreview,
            'seoDescriptionPreview' => $seoDescriptionPreview,
            'maxTags' => ArticleServices::MAX_TAGS,
            'canViewCategories' => Auth::user()?->can(UserPermission::ViewCategories->value) ?? false,
        ];
    }

    /**
     * Prepare and validate all article form inputs.
     *
     * @return array<string, mixed>
     */
    protected function validateFormInputs(?int $ignoreSlugId = null): array
    {
        if (trim($this->tagInput) !== '') {
            $this->addTag();
        }

        $this->title = trim($this->title);
        $this->slug = Str::slug($this->slug !== '' ? $this->slug : $this->title);

        return $this->validate(
            $this->formRules($ignoreSlugId),
            $this->formMessages(),
        );
    }

    /**
     * Map validated form data into the payload expected by ArticleContract.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function formPayloadFromValidated(array $validated): array
    {
        return [
            'title' => $validated['title'],
            'slug' => $validated['slug'],
            'excerpt' => $validated['excerpt'] ?? null,
            'content' => $validated['content'],
            'category_ids' => $validated['selectedCategoryIds'],
            'featured_image_alt' => $validated['featuredImageAlt'] ?? null,
            'featured_image_caption' => $validated['featuredImageCaption'] ?? null,
            'is_featured' => (bool) $validated['isFeatured'],
            'allow_comments' => (bool) $validated['allowComments'],
            'tags' => $this->tags,
            'meta_title' => $validated['metaTitle'] ?? null,
            'meta_description' => $validated['metaDescription'] ?? null,
        ];
    }

    /**
     * Delete any newly uploaded inline images that are no longer referenced in saved content.
     */
    protected function cleanupUnusedUploadedInlineImages(string $savedContent): void
    {
        $unused = array_values(array_filter(
            $this->uploadedInlineImages,
            static fn (string $filename): bool => ! str_contains($savedContent, $filename),
        ));

        if ($unused !== []) {
            $this->articleService->deleteInlineImages($unused);
        }
    }

    /**
     * Extract inline image filenames referenced in a Markdown string.
     *
     * @return list<string>
     */
    protected function extractInlineImageFilenames(string $content): array
    {
        return Article::extractInlineImageFilenames($content);
    }

    /**
     * Filter active categories by the quick search box.
     *
     * @param  Collection<int, Category>|null  $categories
     * @return Collection<int, Category>
     */
    protected function filteredCategories(?Collection $categories = null): Collection
    {
        $source = $categories ?? $this->articleService->getActiveCategories();
        $term = Str::lower(trim($this->categorySearch));

        if ($term === '') {
            return $source;
        }

        return $source->filter(static function (Category $category) use ($term): bool {
            return str_contains(Str::lower($category->name), $term)
                || str_contains(Str::lower($category->slug), $term);
        })->values();
    }

    /**
     * Clear status and error feedback banners.
     */
    protected function clearFeedback(): void
    {
        $this->statusMessage = '';
        $this->errorMessage = '';
    }

    /**
     * Build the real-time editorial readiness checklist for the side panel.
     *
     * @return list<array{label: string, done: bool, required: bool}>
     */
    private function buildReadinessChecklist(int $wordCount, ?bool $slugAvailable, bool $hasCoverImage): array
    {
        return [
            [
                'label' => 'Judul minimal 5 karakter',
                'done' => mb_strlen(trim($this->title)) >= 5,
                'required' => true,
            ],
            [
                'label' => 'Slug URL valid & tersedia',
                'done' => $this->slug !== '' && $slugAvailable === true,
                'required' => true,
            ],
            [
                'label' => 'Minimal 1 kategori dipilih',
                'done' => count($this->selectedCategoryIds) >= 1,
                'required' => true,
            ],
            [
                'label' => 'Isi artikel minimal 50 kata',
                'done' => $wordCount >= 50,
                'required' => false,
            ],
            [
                'label' => 'Ringkasan (excerpt) terisi',
                'done' => trim($this->excerpt) !== '',
                'required' => false,
            ],
            [
                'label' => 'Gambar sampul ditambahkan',
                'done' => $hasCoverImage,
                'required' => false,
            ],
            [
                'label' => 'Meta title atau description SEO',
                'done' => trim($this->metaTitle) !== '' || trim($this->metaDescription) !== '',
                'required' => false,
            ],
        ];
    }

    /**
     * Define validation rules for creating or updating an article.
     *
     * @return array<string, mixed>
     */
    private function formRules(?int $ignoreSlugId = null): array
    {
        $slugUnique = Rule::unique('articles', 'slug');

        if ($ignoreSlugId !== null) {
            $slugUnique->ignore($ignoreSlugId);
        }

        return [
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'slug' => [
                'required',
                'string',
                'max:220',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                $slugUnique,
            ],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'min:10'],
            'selectedCategoryIds' => ['required', 'array', 'min:1'],
            'selectedCategoryIds.*' => [
                'integer',
                Rule::exists('categories', 'id')->where('is_active', true),
            ],
            'featuredImage' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'featuredImageAlt' => ['nullable', 'string', 'max:200'],
            'featuredImageCaption' => ['nullable', 'string', 'max:255'],
            'isFeatured' => ['boolean'],
            'allowComments' => ['boolean'],
            'metaTitle' => ['nullable', 'string', 'max:160'],
            'metaDescription' => ['nullable', 'string', 'max:320'],
        ];
    }

    /**
     * Define Indonesian validation error messages.
     *
     * @return array<string, string>
     */
    private function formMessages(): array
    {
        return [
            'title.required' => 'Judul artikel wajib diisi.',
            'title.min' => 'Judul artikel minimal 3 karakter.',
            'title.max' => 'Judul artikel maksimal 200 karakter.',
            'slug.required' => 'Slug artikel wajib diisi.',
            'slug.max' => 'Slug artikel maksimal 220 karakter.',
            'slug.regex' => 'Slug hanya boleh berisi huruf kecil, angka, dan tanda hubung (-).',
            'slug.unique' => 'Slug artikel sudah digunakan (termasuk yang ada di tempat sampah). Gunakan slug lain.',
            'excerpt.max' => 'Ringkasan artikel maksimal 500 karakter.',
            'content.required' => 'Isi artikel wajib diisi.',
            'content.min' => 'Isi artikel minimal 10 karakter.',
            'selectedCategoryIds.required' => 'Pilih minimal satu kategori untuk artikel.',
            'selectedCategoryIds.min' => 'Pilih minimal satu kategori untuk artikel.',
            'selectedCategoryIds.*.integer' => 'Pilihan kategori tidak valid.',
            'selectedCategoryIds.*.exists' => 'Kategori yang dipilih tidak ditemukan atau sedang nonaktif.',
            'featuredImage.image' => 'Gambar sampul harus berupa berkas gambar yang valid.',
            'featuredImage.mimes' => 'Gambar sampul harus berformat PNG, JPG, JPEG, atau WEBP.',
            'featuredImage.max' => 'Ukuran gambar sampul maksimal 2 MB.',
            'featuredImageAlt.max' => 'Alt text gambar maksimal 200 karakter.',
            'featuredImageCaption.max' => 'Caption gambar maksimal 255 karakter.',
            'metaTitle.max' => 'Meta title maksimal 160 karakter.',
            'metaDescription.max' => 'Meta description maksimal 320 karakter.',
        ];
    }

    /**
     * Safely generate a temporary preview URL for a Livewire uploaded file.
     */
    private function safeTemporaryPreviewUrl(mixed $file): ?string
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
}
