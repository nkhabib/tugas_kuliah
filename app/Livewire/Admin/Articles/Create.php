<?php

namespace App\Livewire\Admin\Articles;

use App\Livewire\Admin\Articles\Concerns\ManagesArticleForm;
use App\Livewire\Concerns\HandlesActionErrors;
use App\Models\Article;
use App\Models\User;
use App\Services\Article\ArticleContract;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
#[Title('Tulis Artikel Baru')]
class Create extends Component
{
    use HandlesActionErrors, ManagesArticleForm, WithFileUploads;

    /** @var array{id: int, title: string, slug: string, reading_time_minutes: int, categories: list<string>, tags_count: int, has_image: bool}|null */
    public ?array $lastCreatedArticle = null;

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
        $this->authorizeFormAction();
    }

    /**
     * Reset all form fields and discard any unsaved inline image uploads.
     */
    public function resetForm(): void
    {
        $this->authorizeFormAction();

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
        $this->authorizeFormAction();
        $this->clearFeedback();

        $validated = $this->validateFormInputs();

        /** @var User $author */
        $author = Auth::user();
        $image = $this->featuredImage instanceof UploadedFile ? $this->featuredImage : null;

        $this->executeSafely(
            function () use ($author, $validated, $image): void {
                $article = $this->articleService->create(
                    author: $author,
                    data: $this->formPayloadFromValidated($validated),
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

                $this->cleanupUnusedUploadedInlineImages($article->content);
                $this->resetFormFields();
                $this->dispatch('article-reset-editor');
                $this->statusMessage = "Artikel draft \"{$article->title}\" berhasil disimpan.";
                $this->dispatch(
                    'swal-notify',
                    icon: 'success',
                    title: 'Draft Tersimpan',
                    text: "Artikel \"{$article->title}\" berhasil dibuat sebagai draft.",
                );
            },
            fallbackMessage: 'Terjadi kesalahan sistem saat menyimpan artikel. Silakan coba lagi.',
            errorTitle: 'Gagal Menyimpan',
            onError: function (string $message, string $title): void {
                $this->errorMessage = $message;
                $this->dispatch('swal-notify', icon: 'error', title: $title, text: $message);
            },
            source: __METHOD__,
        );
    }

    public function render(): View
    {
        $this->authorizeFormAction();

        return view('livewire.admin.articles.create', $this->buildSharedFormViewData());
    }

    /**
     * {@inheritDoc}
     */
    protected function authorizeFormAction(): void
    {
        $user = Auth::user();

        abort_unless($user !== null && Gate::forUser($user)->allows('create', Article::class), 403);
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
            'removeExistingCover',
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
}
