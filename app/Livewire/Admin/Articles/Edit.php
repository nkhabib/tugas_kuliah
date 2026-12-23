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
#[Title('Edit Artikel')]
class Edit extends Component
{
    use HandlesActionErrors, ManagesArticleForm, WithFileUploads;

    public int $articleId;

    /** @var list<string> Inline images already referenced by the persisted article when editing began. */
    public array $existingInlineImages = [];

    /**
     * Inject the article service contract on every Livewire request.
     */
    public function boot(ArticleContract $articleService): void
    {
        $this->articleService = $articleService;
    }

    /**
     * Load and authorize the article for editing.
     */
    public function mount(int $article): void
    {
        $this->articleId = $article;
        [, $record] = $this->resolveAuthorizedArticle();

        abort_if($record->trashed(), 403, 'Artikel di tempat sampah tidak dapat diedit.');

        $this->title = $record->title;
        $this->slug = $record->slug;
        $this->slugManuallyEdited = true;
        $this->excerpt = (string) ($record->excerpt ?? '');
        $this->content = $record->content;
        $this->selectedCategoryIds = $record->categories
            ->pluck('id')
            ->map(static fn (int $id): string => (string) $id)
            ->all();
        $this->featuredImageAlt = (string) ($record->featured_image_alt ?? '');
        $this->featuredImageCaption = (string) ($record->featured_image_caption ?? '');
        $this->tags = array_values($record->tags ?? []);
        $this->isFeatured = $record->is_featured;
        $this->allowComments = $record->allow_comments;
        $this->metaTitle = (string) ($record->meta_title ?? '');
        $this->metaDescription = (string) ($record->meta_description ?? '');
        $this->existingInlineImages = $this->extractInlineImageFilenames($record->content);
    }

    /**
     * Validate and save edits to the article via the service contract.
     */
    public function save(): void
    {
        [$actor, $record] = $this->resolveAuthorizedArticle();
        $this->clearFeedback();

        $validated = $this->validateFormInputs($record->id);
        $image = $this->featuredImage instanceof UploadedFile ? $this->featuredImage : null;

        $this->executeSafely(
            function () use ($actor, $record, $validated, $image): void {
                $updated = $this->articleService->update(
                    actor: $actor,
                    article: $record,
                    data: $this->formPayloadFromValidated($validated),
                    featuredImage: $image,
                    removeCoverImage: $this->removeExistingCover,
                );

                // Clean up any session-uploaded or previously-saved inline images removed from the article.
                $this->cleanupUnusedUploadedInlineImages($updated->content);

                $removedExistingInline = array_values(array_filter(
                    $this->existingInlineImages,
                    static fn (string $filename): bool => ! str_contains($updated->content, $filename),
                ));

                if ($removedExistingInline !== []) {
                    $this->articleService->deleteInlineImages($removedExistingInline);
                }

                $this->existingInlineImages = $this->extractInlineImageFilenames($updated->content);
                $this->uploadedInlineImages = [];
                $this->featuredImage = null;
                $this->removeExistingCover = false;

                $this->statusMessage = "Perubahan artikel \"{$updated->title}\" berhasil disimpan.";
                $this->dispatch(
                    'swal-notify',
                    icon: 'success',
                    title: 'Perubahan Tersimpan',
                    text: "Artikel \"{$updated->title}\" berhasil diperbarui.",
                );
            },
            fallbackMessage: 'Terjadi kesalahan sistem saat memperbarui artikel. Silakan coba lagi.',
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
        [, $record] = $this->resolveAuthorizedArticle();

        $existingCoverUrl = $record->featured_image_path
            ? route('admin.articles.cover', ['article' => $record->id])
            : null;

        return view('livewire.admin.articles.edit', [
            ...$this->buildSharedFormViewData($record->id, $existingCoverUrl),
            'article' => $record,
        ]);
    }

    /**
     * {@inheritDoc}
     */
    protected function authorizeFormAction(): void
    {
        $this->resolveAuthorizedArticle();
    }

    /**
     * Fetch the target article and enforce ArticlePolicy::update authorization.
     *
     * @return array{0: User, 1: Article}
     */
    private function resolveAuthorizedArticle(): array
    {
        /** @var User|null $actor */
        $actor = Auth::user();

        abort_unless($actor !== null && Gate::forUser($actor)->allows('viewAny', Article::class), 403);

        $record = $this->articleService->findByIdWithRelations($this->articleId);

        abort_if($record === null, 404);
        abort_unless(Gate::forUser($actor)->allows('update', $record), 403);

        return [$actor, $record];
    }
}
