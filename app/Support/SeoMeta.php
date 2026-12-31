<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Category;
use App\Models\SiteSetting;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class SeoMeta
{
    public const DEFAULT_ROBOTS = 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

    public const NOINDEX_ROBOTS = 'noindex, follow';

    /**
     * Build standardized SEO metadata and Schema.org JSON-LD graph for the public homepage.
     *
     * @param  LengthAwarePaginator<int, Article>  $articles
     * @return array{
     *     title: string,
     *     description: string,
     *     keywords: string|null,
     *     canonical: string,
     *     robots: string,
     *     ogType: string,
     *     ogImage: string|null,
     *     siteName: string,
     *     locale: string,
     *     prevUrl: string|null,
     *     nextUrl: string|null,
     *     jsonLd: array<string, mixed>,
     * }
     */
    public static function forHomepage(
        SiteSetting $siteSettings,
        ?Category $activeCategory,
        string $search,
        ?Article $headline,
        LengthAwarePaginator $articles,
    ): array {
        $siteName = trim((string) ($siteSettings->site_name ?: 'Portal Editorial'));
        $baseUrl = rtrim(url('/'), '/');
        $isSearch = $search !== '';
        $currentPage = max(1, $articles->currentPage());

        $title = match (true) {
            $isSearch => "Pencarian: \"{$search}\" - {$siteName}",
            $activeCategory instanceof Category => "{$activeCategory->name} - {$siteName}",
            default => trim((string) ($siteSettings->meta_title ?: "{$siteName} - Berita & Artikel Terbaru")),
        };

        $description = match (true) {
            $isSearch => "Hasil pencarian berita dan artikel untuk kata kunci \"{$search}\" di {$siteName}.",
            $activeCategory instanceof Category => trim((string) ($activeCategory->description ?: "Kumpulan berita dan artikel terbaru kategori {$activeCategory->name} di {$siteName}.")),
            default => trim((string) ($siteSettings->meta_description ?: ($siteSettings->description ?: "Portal berita dan artikel terbaru dari {$siteName}."))),
        };

        $canonical = self::resolveCanonical($activeCategory, $isSearch, $currentPage);
        $robots = $isSearch ? self::NOINDEX_ROBOTS : self::DEFAULT_ROBOTS;
        $ogImage = $headline?->publicCoverUrl() ?: $siteSettings->logoUrl();

        $graph = [
            self::organizationSchema($siteSettings, $siteName, $baseUrl),
            self::websiteSchema($siteSettings, $siteName, $baseUrl),
            [
                '@type' => 'CollectionPage',
                '@id' => $canonical.'#webpage',
                'url' => $canonical,
                'name' => $title,
                'description' => $description,
                'inLanguage' => 'id-ID',
                'isPartOf' => ['@id' => $baseUrl.'/#website'],
                'about' => ['@id' => $baseUrl.'/#organization'],
            ],
        ];

        if ($activeCategory instanceof Category) {
            $graph[] = [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    [
                        '@type' => 'ListItem',
                        'position' => 1,
                        'name' => 'Beranda',
                        'item' => route('home'),
                    ],
                    [
                        '@type' => 'ListItem',
                        'position' => 2,
                        'name' => $activeCategory->name,
                        'item' => route('home', ['kategori' => $activeCategory->slug]),
                    ],
                ],
            ];
        }

        $listedArticles = collect();
        if ($headline instanceof Article) {
            $listedArticles->push($headline);
        }
        foreach ($articles->items() as $article) {
            $listedArticles->push($article);
        }

        if ($listedArticles->isNotEmpty()) {
            $items = [];
            foreach ($listedArticles->take(10)->values() as $index => $article) {
                $entry = [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'name' => $article->title,
                    'url' => $article->publicUrl(),
                ];

                $items[] = $entry;
            }

            $graph[] = [
                '@type' => 'ItemList',
                'name' => $activeCategory ? "Daftar Artikel {$activeCategory->name}" : 'Artikel Terbaru',
                'itemListElement' => $items,
            ];
        }

        return [
            'title' => $title,
            'description' => $description,
            'keywords' => $siteSettings->meta_keywords ? trim((string) $siteSettings->meta_keywords) : null,
            'canonical' => $canonical,
            'robots' => $robots,
            'ogType' => 'website',
            'ogImage' => $ogImage,
            'siteName' => $siteName,
            'locale' => 'id_ID',
            'prevUrl' => ! $isSearch ? $articles->previousPageUrl() : null,
            'nextUrl' => ! $isSearch ? $articles->nextPageUrl() : null,
            'jsonLd' => [
                '@context' => 'https://schema.org',
                '@graph' => $graph,
            ],
        ];
    }

    /**
     * Build standardized SEO metadata and NewsArticle JSON-LD graph for a published article detail page.
     *
     * @return array{
     *     title: string,
     *     description: string,
     *     keywords: string|null,
     *     canonical: string,
     *     robots: string,
     *     ogType: string,
     *     ogImage: string|null,
     *     siteName: string,
     *     locale: string,
     *     prevUrl: string|null,
     *     nextUrl: string|null,
     *     jsonLd: array<string, mixed>,
     * }
     */
    public static function forArticle(SiteSetting $siteSettings, Article $article): array
    {
        $siteName = trim((string) ($siteSettings->site_name ?: 'Portal Editorial'));
        $baseUrl = rtrim(url('/'), '/');
        $canonical = $article->publicUrl();
        $primaryCategory = $article->categories->first();

        $metaTitle = trim((string) ($article->meta_title ?: $article->title));
        $title = $metaTitle.' - '.$siteName;
        $description = trim((string) ($article->meta_description ?: $article->summary(160)));
        $ogImage = $article->publicCoverUrl() ?: $siteSettings->logoUrl();

        $keywords = null;
        if (is_array($article->tags) && $article->tags !== []) {
            $keywords = implode(', ', $article->tags);
        } elseif ($siteSettings->meta_keywords) {
            $keywords = trim((string) $siteSettings->meta_keywords);
        }

        $breadcrumbItems = [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Beranda',
                'item' => route('home'),
            ],
        ];

        $position = 2;
        if ($primaryCategory instanceof Category) {
            $breadcrumbItems[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'name' => $primaryCategory->name,
                'item' => route('home', ['kategori' => $primaryCategory->slug]),
            ];
        }

        $breadcrumbItems[] = [
            '@type' => 'ListItem',
            'position' => $position,
            'name' => $article->title,
            'item' => $canonical,
        ];

        $newsArticle = [
            '@type' => 'NewsArticle',
            '@id' => $canonical.'#article',
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $canonical,
            ],
            'headline' => $article->title,
            'description' => $description,
            'inLanguage' => 'id-ID',
            'datePublished' => ($article->published_at ?? $article->created_at)?->toAtomString(),
            'dateModified' => $article->updated_at?->toAtomString(),
            'publisher' => ['@id' => $baseUrl.'/#organization'],
            'author' => [
                '@type' => 'Person',
                'name' => $article->author?->name ?? $siteName,
            ],
        ];

        if ($ogImage !== null) {
            $newsArticle['image'] = [$ogImage];
        }

        if ($primaryCategory instanceof Category) {
            $newsArticle['articleSection'] = $primaryCategory->name;
        }

        if (is_array($article->tags) && $article->tags !== []) {
            $newsArticle['keywords'] = implode(', ', $article->tags);
        }

        return [
            'title' => $title,
            'description' => $description,
            'keywords' => $keywords,
            'canonical' => $canonical,
            'robots' => self::DEFAULT_ROBOTS,
            'ogType' => 'article',
            'ogImage' => $ogImage,
            'siteName' => $siteName,
            'locale' => 'id_ID',
            'prevUrl' => null,
            'nextUrl' => null,
            'jsonLd' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    self::organizationSchema($siteSettings, $siteName, $baseUrl),
                    self::websiteSchema($siteSettings, $siteName, $baseUrl),
                    [
                        '@type' => 'BreadcrumbList',
                        'itemListElement' => $breadcrumbItems,
                    ],
                    $newsArticle,
                ],
            ],
        ];
    }

    /**
     * Safely serialize structured data for embedding inside a <script type="application/ld+json"> tag.
     *
     * @param  array<string, mixed>  $data
     */
    public static function encodeJsonLd(array $data): string
    {
        return json_encode(
            $data,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * Build a clean canonical URL avoiding duplicate query noise.
     */
    private static function resolveCanonical(?Category $activeCategory, bool $isSearch, int $currentPage): string
    {
        if ($isSearch) {
            return route('home');
        }

        $params = [];

        if ($activeCategory instanceof Category) {
            $params['kategori'] = $activeCategory->slug;
        }

        if ($currentPage > 1) {
            $params['page'] = $currentPage;
        }

        return route('home', $params);
    }

    /**
     * @return array<string, mixed>
     */
    private static function organizationSchema(SiteSetting $siteSettings, string $siteName, string $baseUrl): array
    {
        $schema = [
            '@type' => 'NewsMediaOrganization',
            '@id' => $baseUrl.'/#organization',
            'name' => $siteName,
            'url' => $baseUrl.'/',
        ];

        $logoUrl = $siteSettings->logoUrl();
        if ($logoUrl !== null) {
            $schema['logo'] = [
                '@type' => 'ImageObject',
                'url' => $logoUrl,
            ];
        }

        $sameAs = array_map(
            static fn (array $social): string => $social['url'],
            $siteSettings->socialLinks(),
        );

        if ($sameAs !== []) {
            $schema['sameAs'] = $sameAs;
        }

        if ($siteSettings->contact_email) {
            $schema['contactPoint'] = [
                '@type' => 'ContactPoint',
                'contactType' => 'editorial',
                'email' => $siteSettings->contact_email,
            ];
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function websiteSchema(SiteSetting $siteSettings, string $siteName, string $baseUrl): array
    {
        $schema = [
            '@type' => 'WebSite',
            '@id' => $baseUrl.'/#website',
            'url' => $baseUrl.'/',
            'name' => $siteName,
            'description' => trim((string) ($siteSettings->description ?: $siteSettings->meta_description ?: '')),
            'inLanguage' => 'id-ID',
            'publisher' => ['@id' => $baseUrl.'/#organization'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => route('home').'?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];

        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        $normalizedHost = (string) preg_replace('/^www\./', '', $host);

        if ($normalizedHost !== '' && strcasecmp($normalizedHost, $siteName) !== 0) {
            $schema['alternateName'] = [$normalizedHost];
        }

        return $schema;
    }
}
