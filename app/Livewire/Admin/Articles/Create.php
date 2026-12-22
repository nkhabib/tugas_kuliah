<?php

namespace App\Livewire\Admin\Articles;

use App\Enums\UserPermission;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use App\Services\Article\ArticleContract;
use App\Services\Article\ArticleServices;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('layouts.app')]
#[Title('Tulis Artikel Baru')]
class Create extends Component
{
    use WithFileUploads;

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

    /** @var list<string> */
    public array $uploadedInlineImages = [];

    // Feedback
    public string $statusMessage = '';

    public string $errorMessage = '';

    /** @var array{id: int, title: string, slug: string, reading_time_minutes: int, categories: list<string>, tags_count: int, has_image: bool}|null */
    public ?array $lastCreatedArticle = null;

    private ArticleContract $articleService;

    /**
     * Inject the article service contract on every Livewire request.
     */
    public function boot(ArticleContract $articleService): void
    {
        $this->articleService = $articleService;
    }

    /**
     * Ensure the authenticated user has permission to create articles.
     */
    public function mount(): void
    {
        $this->ensureAuthorized();
    }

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
        $this->ensureAuthorized();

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
        $this->ensureAuthorized();

        $this->selectedCategoryIds = [];
    }

    /**
     * Add one or more comma-separated tags from the tag input field.
     */
    public function addTag(): void
    {
        $this->ensureAuthorized();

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
        $this->ensureAuthorized();

        if (! array_key_exists($index, $this->tags)) {
            return;
        }

        unset($this->tags[$index]);
        $this->tags = array_values($this->tags);
        $this->resetValidation('tagInput');
    }

    /**
     * Clear the currently selected temporary cover image upload.
     */
    public function removeFeaturedImage(): void
    {
        $this->ensureAuthorized();

        $this->featuredImage = null;
        $this->resetValidation('featuredImage');
    }

    /**
     * Open the modal for safely uploading and inserting an inline content image.
     */
    public function openInlineImageModal(): void
    {
        $this->ensureAuthorized();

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
        $this->ensureAuthorized();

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

        try {
            $stored = $this->articleService->storeInlineImage($file);
        } catch (InvalidArgumentException $exception) {
            $this->addError('inlineImageFile', $exception->getMessage());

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
     * Immediately remove an inline image uploaded in the current draft from both content and storage.
     */
    public function removeInlineImage(string $filename): void
    {
        $this->ensureAuthorized();

        if (preg_match(Article::INLINE_FILENAME_PATTERN, $filename) !== 1) {
            return;
        }

        if (! in_array($filename, $this->uploadedInlineImages, true)) {
            return;
        }

        $this->articleService->deleteInlineImages([$filename]);

        $this->uploadedInlineImages = array_values(array_filter(
            $this->uploadedInlineImages,
            static fn (string $item): bool => $item !== $filename,
        ));

        $escapedFilename = preg_quote($filename, '/');
        $cleaned = (string) preg_replace(
            '/!\[[^\]]*\]\(\/khabib\/article-media\/'.$escapedFilename.'\)\s*/',
            '',
            $this->content,
        );
        $this->content = trim((string) preg_replace('/\n{3,}/', "\n\n", $cleaned));

        $this->dispatch('swal-notify', icon: 'info', title: 'Gambar Dihapus', text: 'Gambar dihapus dari editor dan dari penyimpanan server.');
    }

    /**
     * Safely generate a temporary preview URL for the selected inline image upload.
     */
    public function inlineImagePreviewUrl(): ?string
    {
        if (! $this->inlineImageFile instanceof UploadedFile) {
            return null;
        }

        try {
            if (method_exists($this->inlineImageFile, 'isPreviewable') && ! $this->inlineImageFile->isPreviewable()) {
                return null;
            }

            return $this->inlineImageFile->temporaryUrl();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Reset all form fields back to their clean initial state.
     */
    public function resetForm(): void
    {
        $this->ensureAuthorized();

        if ($this->uploadedInlineImages !== []) {
            $this->articleService->deleteInlineImages($this->uploadedInlineImages);
        }

        $this->resetFormFields();
        $this->clearFeedback();
        $this->lastCreatedArticle = null;
        $this->dispatch('article-reset-editor');
        $this->dispatch('swal-notify', icon: 'info', title: 'Form Dikosongkan', text: 'Seluruh isian artikel telah diatur ulang.');
    }

    /**
     * Validate inputs and persist a new draft article via the service contract.
     */
    public function save(): void
    {
        $this->ensureAuthorized();
        $this->clearFeedback();

        // Fold any pending tag text so authors do not lose a tag typed right before saving.
        if (trim($this->tagInput) !== '') {
            $this->addTag();
        }

        $this->title = trim($this->title);
        $this->slug = Str::slug($this->slug !== '' ? $this->slug : $this->title);

        $validated = $this->validate(
            $this->formRules(),
            $this->formMessages(),
        );

        /** @var User $author */
        $author = Auth::user();
        $image = $this->featuredImage instanceof UploadedFile ? $this->featuredImage : null;

        try {
            $article = $this->articleService->create(
                author: $author,
                data: [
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
                ],
                featuredImage: $image,
            );

            $this->lastCreatedArticle = [
                'id' => $article->id,
                'title' => $article->title,
                'slug' => $article->slug,
                'reading_time_minutes' => $article->reading_time_minutes,
                'categories' => $article->categories->pluck('name')->values()->all(),
                'tags_count' => count($article->tags ?? []),
                'has_image' => $article->featured_image_path !== null,
            ];

            $unusedInlineImages = array_values(array_filter(
                $this->uploadedInlineImages,
                static fn (string $filename): bool => ! str_contains($article->content, $filename),
            ));

            if ($unusedInlineImages !== []) {
                $this->articleService->deleteInlineImages($unusedInlineImages);
            }

            $this->resetFormFields();
            $this->dispatch('article-reset-editor');
            $this->statusMessage = "Artikel draft \"{$article->title}\" berhasil disimpan.";
            $this->dispatch(
                'swal-notify',
                icon: 'success',
                title: 'Draft Tersimpan',
                text: "Artikel \"{$article->title}\" berhasil dibuat sebagai draft.",
            );
        } catch (InvalidArgumentException $exception) {
            $this->errorMessage = $exception->getMessage();
            $this->dispatch('swal-notify', icon: 'error', title: 'Gagal Menyimpan', text: $exception->getMessage());
        }
    }

    /**
     * Safely generate a temporary preview URL for the selected cover image.
     */
    public function featuredImagePreviewUrl(): ?string
    {
        if (! $this->featuredImage instanceof UploadedFile) {
            return null;
        }

        try {
            if (method_exists($this->featuredImage, 'isPreviewable') && ! $this->featuredImage->isPreviewable()) {
                return null;
            }

            return $this->featuredImage->temporaryUrl();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Render sanitized Markdown preview for the article body.
     */
    public function previewHtml(): string
    {
        return Article::renderSafeMarkdown($this->content);
    }

    public function render(): View
    {
        $this->ensureAuthorized();

        $allCategories = $this->articleService->getActiveCategories();
        $filteredCategories = $this->filteredCategories($allCategories);

        $wordCount = Article::countWords($this->content);
        $readingTime = Article::estimateReadingTime($this->content);
        $slugAvailable = $this->slug !== '' ? $this->articleService->isSlugAvailable($this->slug) : null;

        $readinessItems = $this->buildReadinessChecklist($wordCount, $slugAvailable);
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

        $canViewCategories = Auth::user()?->can(UserPermission::ViewCategories->value) ?? false;

        return view('livewire.admin.articles.create', [
            'allCategoriesCount' => $allCategories->count(),
            'categories' => $filteredCategories,
            'wordCount' => $wordCount,
            'readingTime' => $readingTime,
            'slugAvailable' => $slugAvailable,
            'imagePreviewUrl' => $this->featuredImagePreviewUrl(),
            'inlineImagePreviewUrl' => $this->inlineImagePreviewUrl(),
            'previewHtml' => $this->editorTab === 'preview' ? $this->previewHtml() : '',
            'readinessItems' => $readinessItems,
            'completedChecks' => $completedChecks,
            'readinessPercent' => $readinessPercent,
            'seoTitlePreview' => $seoTitlePreview,
            'seoDescriptionPreview' => $seoDescriptionPreview,
            'maxTags' => ArticleServices::MAX_TAGS,
            'canViewCategories' => $canViewCategories,
        ]);
    }

    /**
     * Filter active categories by the quick search box.
     *
     * @param  Collection<int, Category>|null  $categories
     * @return Collection<int, Category>
     */
    private function filteredCategories($categories = null)
    {
        $source = $categories ?? $this->articleService->getActiveCategories();
        $term = Str::lower(trim($this->categorySearch));

        if ($term === '') {
            return $source;
        }

        return $source->filter(static function ($category) use ($term): bool {
            return str_contains(Str::lower($category->name), $term)
                || str_contains(Str::lower($category->slug), $term);
        })->values();
    }

    /**
     * Build the real-time editorial readiness checklist for the side panel.
     *
     * @return list<array{label: string, done: bool, required: bool}>
     */
    private function buildReadinessChecklist(int $wordCount, ?bool $slugAvailable): array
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
                'done' => $this->featuredImage instanceof UploadedFile,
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
     * Define validation rules for creating an article.
     *
     * @return array<string, mixed>
     */
    private function formRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'slug' => [
                'required',
                'string',
                'max:220',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('articles', 'slug'),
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
     * Reset all editable form state back to defaults.
     */
    private function resetFormFields(): void
    {
        $this->reset([
            'title',
            'slug',
            'slugManuallyEdited',
            'excerpt',
            'content',
            'selectedCategoryIds',
            'categorySearch',
            'featuredImage',
            'featuredImageAlt',
            'featuredImageCaption',
            'tagInput',
            'tags',
            'isFeatured',
            'metaTitle',
            'metaDescription',
            'showInlineImageModal',
            'inlineImageFile',
            'inlineImageAlt',
            'uploadedInlineImages',
        ]);

        $this->allowComments = true;
        $this->editorTab = 'visual';
        $this->resetValidation();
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
     * Ensure the current authenticated user can create articles.
     */
    private function ensureAuthorized(): void
    {
        $user = Auth::user();

        abort_unless($user !== null && $user->can(UserPermission::CreateArticles->value), 403);
    }
}
