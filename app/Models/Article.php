<?php

namespace App\Models;

use App\Enums\ArticleEditRequestStatus;
use App\Enums\ArticleRequestType;
use App\Enums\ArticleStatus;
use App\Observers\ArticleObserver;
use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[ObservedBy([ArticleObserver::class])]
#[Fillable([
    'author_id',
    'updated_by',
    'title',
    'slug',
    'excerpt',
    'content',
    'featured_image_path',
    'featured_image_alt',
    'featured_image_caption',
    'status',
    'edit_request_status',
    'edit_request_type',
    'edit_request_reason',
    'edit_requested_by',
    'edit_requested_at',
    'edit_request_reviewed_by',
    'edit_request_reviewed_at',
    'edit_request_rejection_reason',
    'is_featured',
    'allow_comments',
    'is_ai_generated',
    'ai_trend_topic',
    'ai_image_provider',
    'ai_generated_at',
    'ai_sources',
    'tags',
    'reading_time_minutes',
    'views_count',
    'meta_title',
    'meta_description',
    'published_at',
    'published_by',
    'deleted_by',
])]
class Article extends Model
{
    /** @use HasFactory<ArticleFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    public const STORAGE_DISK = 'local';

    public const STORAGE_DIRECTORY = 'articles/covers';

    public const INLINE_IMAGE_DIRECTORY = 'articles/inline';

    public const INLINE_FILENAME_PATTERN = '/^inline-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(png|jpg|jpeg|webp)$/';

    public const COVER_FILENAME_PATTERN = '/^cover-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(png|jpg|jpeg|webp)$/';

    public const WORDS_PER_MINUTE = 200;

    /**
     * Extract unique validated inline image filenames referenced in Markdown content.
     *
     * @return list<string>
     */
    public static function extractInlineImageFilenames(string $content): array
    {
        if (preg_match_all('/\/khabib\/article-media\/(inline-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(?:png|jpg|jpeg|webp))/', $content, $matches) === 0) {
            return [];
        }

        return array_values(array_unique($matches[1]));
    }

    /**
     * Count clean words from article content (strips basic Markdown markers and HTML tags).
     */
    public static function countWords(string $content): int
    {
        $plain = strip_tags($content);
        $plain = (string) preg_replace('/^:::align-(?:left|center|right|justify)\s*$/m', ' ', $plain);
        $plain = (string) preg_replace('/^:::\s*$/m', ' ', $plain);
        $plain = (string) preg_replace('/[#*_`~>\-\[\]\(\)!]+/', ' ', $plain);
        $words = preg_split('/\s+/u', trim($plain), -1, PREG_SPLIT_NO_EMPTY);

        return is_array($words) ? count($words) : 0;
    }

    /**
     * Estimate article reading duration in minutes (minimum 1 minute).
     */
    public static function estimateReadingTime(string $content): int
    {
        $wordCount = self::countWords($content);

        if ($wordCount === 0) {
            return 1;
        }

        return max(1, (int) ceil($wordCount / self::WORDS_PER_MINUTE));
    }

    /**
     * Render Markdown content to sanitized HTML, supporting safe :::align-(left|center|right|justify) blocks
     * and stripping raw HTML and unsafe link/image schemes.
     */
    public static function renderSafeMarkdown(string $content): string
    {
        $trimmed = trim($content);

        if ($trimmed === '') {
            return '';
        }

        $alignClasses = [
            'left' => 'text-left',
            'center' => 'text-center',
            'right' => 'text-right',
            'justify' => 'text-justify',
        ];

        $pattern = '/^:::align-(left|center|right|justify)[ \t]*\r?\n([\s\S]*?)\r?\n:::[ \t]*$/m';
        $output = [];
        $offset = 0;

        if (preg_match_all($pattern, $trimmed, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $fullStart = $match[0][1];
                $fullLength = strlen($match[0][0]);

                if ($fullStart > $offset) {
                    $before = substr($trimmed, $offset, $fullStart - $offset);
                    $renderedBefore = self::renderMarkdownFragment($before);
                    if ($renderedBefore !== '') {
                        $output[] = $renderedBefore;
                    }
                }

                $align = strtolower($match[1][0]);
                $inner = $match[2][0];
                $renderedInner = trim(self::renderMarkdownFragment($inner));

                if ($renderedInner !== '') {
                    $class = $alignClasses[$align] ?? 'text-left';
                    $output[] = sprintf('<div class="%s">%s</div>', $class, $renderedInner);
                }

                $offset = $fullStart + $fullLength;
            }
        }

        if ($offset < strlen($trimmed)) {
            $tail = self::renderMarkdownFragment(substr($trimmed, $offset));
            if ($tail !== '') {
                $output[] = $tail;
            }
        }

        return implode("\n", $output);
    }

    /**
     * Render a single Markdown fragment into sanitized HTML with strict image src validation.
     */
    private static function renderMarkdownFragment(string $content): string
    {
        $trimmed = trim($content);

        if ($trimmed === '') {
            return '';
        }

        $html = Str::markdown($trimmed, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        // Allow only single-slash relative paths or http(s) URLs on rendered images (blocks data:, javascript:, etc.).
        return (string) preg_replace_callback(
            '/<img\b([^>]*)>/i',
            static function (array $matches): string {
                $attrs = $matches[1];

                if (! preg_match('/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attrs, $srcMatch)) {
                    return '';
                }

                $src = html_entity_decode(trim($srcMatch[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $isSafeRelative = str_starts_with($src, '/') && ! str_starts_with($src, '//');
                $isSafeHttp = (bool) preg_match('/^https?:\/\//i', $src);

                if (! $isSafeRelative && ! $isSafeHttp) {
                    return '';
                }

                $alt = '';
                if (preg_match('/\balt\s*=\s*(["\'])(.*?)\1/i', $attrs, $altMatch)) {
                    $alt = html_entity_decode($altMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }

                return sprintf(
                    '<img src="%s" alt="%s" loading="lazy" decoding="async" referrerpolicy="no-referrer">',
                    e($src),
                    e($alt),
                );
            },
            $html,
        );
    }

    /**
     * Return a clean plain-text summary preferring the explicit excerpt over stripped content.
     */
    public function summary(int $limit = 160): string
    {
        $source = trim((string) ($this->excerpt ?? ''));

        if ($source === '') {
            $source = strip_tags((string) $this->content);
            $source = (string) preg_replace('/^:::align-(?:left|center|right|justify)\s*$/m', ' ', $source);
            $source = (string) preg_replace('/^:::\s*$/m', ' ', $source);
            $source = (string) preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', $source);
            $source = (string) preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $source);
            $source = (string) preg_replace('/[#*_`~>]+/', ' ', $source);
        }

        $normalized = trim((string) preg_replace('/\s+/u', ' ', $source));

        return Str::limit($normalized, $limit);
    }

    /**
     * Format the publication timestamp in Indonesian locale for public display.
     */
    public function formattedPublishedDate(string $format = 'd M Y'): string
    {
        if ($this->published_at === null) {
            return 'Terbaru';
        }

        return $this->published_at->copy()->locale('id')->translatedFormat($format);
    }

    /**
     * Determine whether this article is published, active, and visible to public visitors.
     */
    public function isPubliclyVisible(): bool
    {
        return ! $this->trashed()
            && $this->status === ArticleStatus::Published
            && ($this->published_at === null || $this->published_at->lessThanOrEqualTo(now()));
    }

    /**
     * Build the canonical public URL for reading this article.
     */
    public function publicUrl(): string
    {
        return route('articles.show', ['slug' => $this->slug]);
    }

    /**
     * Render sanitized Markdown for public readers, rewriting admin inline media URLs
     * to the article-scoped public media endpoint.
     */
    public function renderPublicSafeMarkdown(): string
    {
        $html = self::renderSafeMarkdown((string) $this->content);

        if ($html === '') {
            return '';
        }

        return (string) preg_replace_callback(
            '/src="\/khabib\/article-media\/(inline-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(?:png|jpg|jpeg|webp))"/i',
            fn (array $matches): string => 'src="'.e(route('articles.media.public', [
                'article' => $this->id,
                'filename' => $matches[1],
            ], false)).'"',
            $html,
        );
    }

    /**
     * Build a cache-busted public route URL for a published article's cover image.
     */
    public function publicCoverUrl(): ?string
    {
        $path = trim((string) ($this->featured_image_path ?? ''));

        if ($path === '') {
            return null;
        }

        return route('articles.cover.public', [
            'article' => $this->id,
            'v' => substr(sha1($path), 0, 10),
        ]);
    }

    /**
     * Resolve the effective request type, defaulting legacy rows without a stored type to Edit.
     */
    public function effectiveRequestType(): ArticleRequestType
    {
        return $this->edit_request_type ?? ArticleRequestType::Edit;
    }

    /**
     * Get the author who created this article.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Get the user who last edited this article.
     *
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who published this article.
     *
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /**
     * Get the user who moved this article to the trash.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get the user who submitted the latest edit request for this article.
     *
     * @return BelongsTo<User, $this>
     */
    public function editRequester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edit_requested_by');
    }

    /**
     * Get the admin who approved or rejected the latest edit request.
     *
     * @return BelongsTo<User, $this>
     */
    public function editReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edit_request_reviewed_by');
    }

    /**
     * Get the categories assigned to this article.
     *
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'article_category')
            ->withTimestamps();
    }

    /**
     * Configure automatic Spatie activity logging for article lifecycle events.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('articles')
            ->logOnly([
                'author_id',
                'title',
                'slug',
                'excerpt',
                'status',
                'is_featured',
                'allow_comments',
                'tags',
                'reading_time_minutes',
                'featured_image_path',
                'featured_image_alt',
                'featured_image_caption',
                'meta_title',
                'meta_description',
                'published_at',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $eventName): string => match ($eventName) {
                'created' => "Created article ':subject.title'.",
                'updated' => "Updated article ':subject.title'.",
                'deleted' => "Moved article ':subject.title' to trash.",
                'restored' => "Restored article ':subject.title' from trash.",
                default => "Article ':subject.title' {$eventName}.",
            });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ArticleStatus::class,
            'edit_request_status' => ArticleEditRequestStatus::class,
            'edit_request_type' => ArticleRequestType::class,
            'edit_requested_at' => 'datetime',
            'edit_request_reviewed_at' => 'datetime',
            'is_featured' => 'boolean',
            'allow_comments' => 'boolean',
            'is_ai_generated' => 'boolean',
            'ai_generated_at' => 'datetime',
            'ai_sources' => 'array',
            'tags' => 'array',
            'reading_time_minutes' => 'integer',
            'views_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }
}
