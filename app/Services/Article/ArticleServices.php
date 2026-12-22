<?php

namespace App\Services\Article;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class ArticleServices implements ArticleContract
{
    public const MAX_TAGS = 10;

    public const MAX_TAG_LENGTH = 30;

    public const MAX_IMAGE_DIMENSION = 6000;

    private const ALLOWED_IMAGE_EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    private const EXTENSION_TO_MIME = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    /**
     * {@inheritDoc}
     */
    public function getActiveCategories(): Collection
    {
        return Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'description']);
    }

    /**
     * {@inheritDoc}
     */
    public function isSlugAvailable(string $slug): bool
    {
        $normalized = Str::slug($slug);

        if ($normalized === '') {
            return false;
        }

        return ! Article::withTrashed()
            ->where('slug', $normalized)
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function storeInlineImage(UploadedFile $image): array
    {
        $stored = $this->validateAndStoreImage($image, Article::INLINE_IMAGE_DIRECTORY, 'inline');

        return [
            'filename' => $stored['filename'],
            'url' => route('admin.articles.media.show', ['filename' => $stored['filename']], false),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function resolveInlineImage(string $filename): ?array
    {
        if (preg_match(Article::INLINE_FILENAME_PATTERN, $filename) !== 1) {
            return null;
        }

        $relativePath = Article::INLINE_IMAGE_DIRECTORY.'/'.$filename;
        $disk = Storage::disk(Article::STORAGE_DISK);

        if (! $disk->exists($relativePath)) {
            return null;
        }

        $baseDir = realpath($disk->path(Article::INLINE_IMAGE_DIRECTORY));
        $fullPath = realpath($disk->path($relativePath));

        if ($baseDir === false || $fullPath === false || ! str_starts_with($fullPath, $baseDir.DIRECTORY_SEPARATOR)) {
            return null;
        }

        $extension = Str::lower(pathinfo($filename, PATHINFO_EXTENSION));
        $mime = self::EXTENSION_TO_MIME[$extension] ?? null;

        if ($mime === null) {
            return null;
        }

        $lastModified = (int) $disk->lastModified($relativePath);

        return [
            'path' => $fullPath,
            'mime' => $mime,
            'last_modified' => $lastModified,
            'etag' => sha1($relativePath.'|'.$lastModified),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function deleteInlineImages(array $filenames): void
    {
        $disk = Storage::disk(Article::STORAGE_DISK);

        foreach (array_unique($filenames) as $filename) {
            if (! is_string($filename) || preg_match(Article::INLINE_FILENAME_PATTERN, $filename) !== 1) {
                continue;
            }

            $relativePath = Article::INLINE_IMAGE_DIRECTORY.'/'.$filename;

            if ($disk->exists($relativePath)) {
                $disk->delete($relativePath);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function create(User $author, array $data, ?UploadedFile $featuredImage = null): Article
    {
        $attributes = $this->normalizeAttributes($data);
        $this->ensureUniqueSlug($attributes['slug']);

        $categories = $this->resolveActiveCategories($data['category_ids'] ?? []);

        $storedImagePath = null;

        try {
            if ($featuredImage instanceof UploadedFile) {
                $storedImagePath = $this->storeFeaturedImage($featuredImage);
            }

            $article = DB::transaction(function () use ($author, $attributes, $categories, $storedImagePath): Article {
                $article = Article::query()->create([
                    ...$attributes,
                    'author_id' => $author->id,
                    'featured_image_path' => $storedImagePath,
                    // Step 1 always creates articles as Draft; publishing is handled in the Publish workflow.
                    'status' => ArticleStatus::Draft,
                    'published_at' => null,
                    'views_count' => 0,
                ]);

                $categoryIds = $categories->pluck('id')->all();
                $article->categories()->sync($categoryIds);

                $categoryNames = $categories->pluck('name')->values()->all();

                activity('articles')
                    ->performedOn($article)
                    ->causedBy($author)
                    ->event('categories_assigned')
                    ->withProperties([
                        'category_ids' => $categoryIds,
                        'categories' => $categoryNames,
                    ])
                    ->log("Assigned categories to article '{$article->title}'.");

                return $article->refresh()->load(['author', 'categories']);
            });

            return $article;
        } catch (Throwable $exception) {
            if ($storedImagePath !== null) {
                Storage::disk(Article::STORAGE_DISK)->delete($storedImagePath);
            }

            throw $exception;
        }
    }

    /**
     * Normalize article scalar attributes and compute reading time automatically.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeAttributes(array $data): array
    {
        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '') {
            throw new InvalidArgumentException('Judul artikel wajib diisi.');
        }

        if (mb_strlen($title) > 200) {
            throw new InvalidArgumentException('Judul artikel maksimal 200 karakter.');
        }

        $rawSlug = trim((string) ($data['slug'] ?? ''));
        $slug = Str::slug($rawSlug !== '' ? $rawSlug : $title);

        if ($slug === '') {
            throw new InvalidArgumentException('Slug artikel tidak valid.');
        }

        if (mb_strlen($slug) > 220) {
            throw new InvalidArgumentException('Slug artikel maksimal 220 karakter.');
        }

        $content = trim((string) ($data['content'] ?? ''));

        if ($content === '') {
            throw new InvalidArgumentException('Isi artikel wajib diisi.');
        }

        $excerpt = $this->nullableTrim($data['excerpt'] ?? null);
        $featuredImageAlt = $this->nullableTrim($data['featured_image_alt'] ?? null);
        $featuredImageCaption = $this->nullableTrim($data['featured_image_caption'] ?? null);
        $metaTitle = $this->nullableTrim($data['meta_title'] ?? null);
        $metaDescription = $this->nullableTrim($data['meta_description'] ?? null);
        $tags = $this->normalizeTags($data['tags'] ?? null);

        return [
            'title' => $title,
            'slug' => $slug,
            'excerpt' => $excerpt,
            'content' => $content,
            'featured_image_alt' => $featuredImageAlt,
            'featured_image_caption' => $featuredImageCaption,
            'is_featured' => (bool) ($data['is_featured'] ?? false),
            'allow_comments' => (bool) ($data['allow_comments'] ?? true),
            'tags' => $tags !== [] ? $tags : null,
            'reading_time_minutes' => Article::estimateReadingTime($content),
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
        ];
    }

    /**
     * Ensure slug is unique across both active and soft-deleted articles.
     */
    private function ensureUniqueSlug(string $slug): void
    {
        $existing = Article::withTrashed()
            ->where('slug', $slug)
            ->first(['id', 'deleted_at']);

        if ($existing === null) {
            return;
        }

        if ($existing->trashed()) {
            throw new InvalidArgumentException('Slug artikel sudah digunakan oleh artikel di tempat sampah. Gunakan slug lain.');
        }

        throw new InvalidArgumentException('Slug artikel sudah digunakan. Silakan ubah slug agar unik.');
    }

    /**
     * Validate and resolve selected category IDs to active Category models.
     *
     * @param  array<int, int|string>  $rawCategoryIds
     * @return Collection<int, Category>
     */
    private function resolveActiveCategories(array $rawCategoryIds): Collection
    {
        $categoryIds = collect($rawCategoryIds)
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($categoryIds === []) {
            throw new InvalidArgumentException('Pilih minimal satu kategori aktif untuk artikel.');
        }

        $categories = Category::query()
            ->whereIn('id', $categoryIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        if ($categories->count() !== count($categoryIds)) {
            throw new InvalidArgumentException('Satu atau lebih kategori yang dipilih tidak ditemukan atau sedang nonaktif.');
        }

        return $categories;
    }

    /**
     * Clean, deduplicate, and bound article tags.
     *
     * @return list<string>
     */
    private function normalizeTags(mixed $rawTags): array
    {
        $items = match (true) {
            is_array($rawTags) => $rawTags,
            is_string($rawTags) => explode(',', $rawTags),
            default => [],
        };

        $normalized = [];
        $seen = [];

        foreach ($items as $item) {
            if (! is_string($item)) {
                continue;
            }

            $tag = trim((string) preg_replace('/\s+/u', ' ', $item));

            if ($tag === '') {
                continue;
            }

            $tag = mb_substr($tag, 0, self::MAX_TAG_LENGTH);
            $key = Str::lower($tag);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $normalized[] = $tag;

            if (count($normalized) >= self::MAX_TAGS) {
                break;
            }
        }

        return $normalized;
    }

    /**
     * Store a validated cover image in private storage with a safe UUID filename.
     */
    private function storeFeaturedImage(UploadedFile $file): string
    {
        return $this->validateAndStoreImage($file, Article::STORAGE_DIRECTORY, 'cover')['path'];
    }

    /**
     * Strictly validate a raster image (MIME, actual dimensions) and save it on filesystem storage.
     *
     * @return array{filename: string, path: string}
     */
    private function validateAndStoreImage(UploadedFile $file, string $directory, string $prefix): array
    {
        $mime = (string) ($file->getMimeType() ?? '');
        $extension = self::ALLOWED_IMAGE_EXTENSIONS[$mime] ?? null;

        if ($extension === null) {
            throw new InvalidArgumentException('Format gambar tidak didukung. Gunakan PNG, JPG, JPEG, atau WEBP.');
        }

        $realPath = $file->getRealPath();
        $dimensions = is_string($realPath) && $realPath !== '' ? @getimagesize($realPath) : false;

        if ($dimensions === false || $dimensions[0] <= 0 || $dimensions[1] <= 0) {
            throw new InvalidArgumentException('Berkas yang diunggah bukan gambar yang valid.');
        }

        if ($dimensions[0] > self::MAX_IMAGE_DIMENSION || $dimensions[1] > self::MAX_IMAGE_DIMENSION) {
            throw new InvalidArgumentException('Dimensi gambar terlalu besar (maksimal '.self::MAX_IMAGE_DIMENSION.' × '.self::MAX_IMAGE_DIMENSION.' piksel).');
        }

        $filename = $prefix.'-'.Str::uuid().'.'.$extension;
        $storedPath = $file->storeAs($directory, $filename, Article::STORAGE_DISK);

        if ($storedPath === false) {
            throw new InvalidArgumentException('Gagal menyimpan berkas gambar artikel.');
        }

        return [
            'filename' => $filename,
            'path' => $storedPath,
        ];
    }

    /**
     * Trim a scalar value and convert empty strings to null.
     */
    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }
}
