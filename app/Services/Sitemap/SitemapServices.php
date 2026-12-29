<?php

namespace App\Services\Sitemap;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Services\SiteSetting\SiteSettingContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use XMLWriter;

class SitemapServices implements SitemapContract
{
    private const XML_NAMESPACE = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1'];

    public function __construct(
        private readonly SiteSettingContract $siteSettingService,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function getEntries(): array
    {
        $baseUrl = $this->resolveBaseUrl();
        $siteSetting = $this->siteSettingService->get();
        $lastmod = $siteSetting->exists && $siteSetting->updated_at instanceof Carbon
            ? $siteSetting->updated_at->toAtomString()
            : null;

        $entries = [
            [
                'loc' => $baseUrl.'/',
                'lastmod' => $lastmod,
                'changefreq' => 'weekly',
                'priority' => '1.0',
            ],
            [
                'loc' => $baseUrl.'/kebijakan-privasi',
                'lastmod' => $lastmod,
                'changefreq' => 'yearly',
                'priority' => '0.5',
            ],
            [
                'loc' => $baseUrl.'/hapus-data',
                'lastmod' => $lastmod,
                'changefreq' => 'yearly',
                'priority' => '0.5',
            ],
        ];

        Article::query()
            ->select(['id', 'slug', 'updated_at'])
            ->where('status', ArticleStatus::Published->value)
            ->where(static function (Builder $query): void {
                $query->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            })
            ->orderBy('id')
            ->chunkById(500, static function ($articles) use (&$entries, $baseUrl): void {
                foreach ($articles as $article) {
                    $entries[] = [
                        'loc' => $baseUrl.'/artikel/'.$article->slug,
                        'lastmod' => $article->updated_at?->toAtomString(),
                        'changefreq' => 'monthly',
                        'priority' => '0.8',
                    ];
                }
            });

        return $entries;
    }

    /**
     * {@inheritDoc}
     */
    public function generateXml(): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->setIndent(true);
        $writer->setIndentString('    ');
        $writer->startDocument('1.0', 'UTF-8');

        $writer->startElement('urlset');
        $writer->writeAttribute('xmlns', self::XML_NAMESPACE);

        foreach ($this->getEntries() as $entry) {
            $writer->startElement('url');
            $writer->writeElement('loc', $entry['loc']);

            if ($entry['lastmod'] !== null) {
                $writer->writeElement('lastmod', $entry['lastmod']);
            }

            $writer->writeElement('changefreq', $entry['changefreq']);
            $writer->writeElement('priority', $entry['priority']);
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    /**
     * {@inheritDoc}
     */
    public function generateRobotsTxt(): string
    {
        $sitemapUrl = $this->resolveBaseUrl().'/sitemap.xml';

        return implode("\n", [
            'User-agent: *',
            'Allow: /',
            'Disallow: /khabib',
            'Disallow: /member',
            'Disallow: /oauth',
            'Disallow: /ads/*/click',
            '',
            'Sitemap: '.$sitemapUrl,
            '',
        ]);
    }

    /**
     * Resolve the canonical public base URL, preferring a valid non-local APP_URL.
     */
    private function resolveBaseUrl(): string
    {
        $configuredUrl = rtrim(trim((string) config('app.url')), '/');
        $scheme = Str::lower((string) parse_url($configuredUrl, PHP_URL_SCHEME));
        $host = Str::lower((string) parse_url($configuredUrl, PHP_URL_HOST));

        if (
            in_array($scheme, ['http', 'https'], true)
            && $host !== ''
            && ! in_array($host, self::LOCAL_HOSTS, true)
            && filter_var($configuredUrl, FILTER_VALIDATE_URL) !== false
        ) {
            return $configuredUrl;
        }

        return rtrim(url('/'), '/');
    }
}
