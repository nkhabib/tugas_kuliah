<?php

namespace App\Services\AiArticle;

use App\Models\Article;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SimpleXMLElement;
use Throwable;

class GoogleTrendsServices implements GoogleTrendsContract
{
    /** @var list<string> Common filler words excluded when comparing trend topic similarity. */
    private const STOPWORDS = [
        'dan', 'yang', 'di', 'ke', 'dari', 'ini', 'itu', 'hari', 'saat', 'baru',
        'saja', 'terbaru', 'info', 'menit', 'jam', 'lalu', 'pagi', 'siang', 'sore',
        'malam', 'kemarin', 'besok', 'apa', 'siapa', 'kapan', 'dimana', 'untuk',
        'dengan', 'pada', 'adalah', 'akan', 'bisa', 'cara', 'update', 'live',
        'berita', 'viral', 'trending', 'the', 'and', 'for', 'with', 'from',
        'today', 'now', 'new', 'latest', 'news', 'vs',
    ];

    /**
     * {@inheritDoc}
     */
    public function fetchFreshTopics(int $limit = 5): array
    {
        $boundedLimit = max(1, min(10, $limit));
        $rssUrl = trim((string) config('services.google_trends.rss_url', 'https://trends.google.com/trending/rss?geo=ID'));
        $timeout = max(5, (int) config('services.google_trends.timeout', 20));

        if ($rssUrl === '' || filter_var($rssUrl, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('GOOGLE_TRENDS_RSS_URL tidak valid.');
        }

        $response = Http::withHeaders([
            'User-Agent' => 'Mozilla/5.0 (compatible; PortalBeritaTrendBot/1.0)',
            'Accept' => 'application/rss+xml, application/xml, text/xml;q=0.9, */*;q=0.8',
        ])
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->connectTimeout(10)
            ->timeout($timeout)
            ->get($rssUrl);

        if (! $response->successful()) {
            throw new InvalidArgumentException("Gagal mengambil RSS Google Trends Indonesia (HTTP {$response->status()}).");
        }

        $xmlBody = trim($response->body());

        if ($xmlBody === '') {
            throw new InvalidArgumentException('RSS Google Trends Indonesia mengembalikan respons kosong.');
        }

        $previousUseErrors = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($xmlBody, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseErrors);
        }

        if (! $xml instanceof SimpleXMLElement || ! isset($xml->channel->item)) {
            throw new InvalidArgumentException('Format XML RSS Google Trends Indonesia tidak valid.');
        }

        $existingTopics = Article::withTrashed()
            ->whereNotNull('ai_trend_topic')
            ->pluck('ai_trend_topic')
            ->map(static fn (mixed $topic): string => Str::lower(trim((string) $topic)))
            ->filter()
            ->flip()
            ->all();

        $recentTopics = Article::withTrashed()
            ->whereNotNull('ai_trend_topic')
            ->where('created_at', '>=', now()->subHours(24))
            ->pluck('ai_trend_topic')
            ->map(static fn (mixed $topic): string => trim((string) $topic))
            ->filter()
            ->values()
            ->all();

        $namespaces = $xml->getNamespaces(true);
        $htNamespace = $namespaces['ht'] ?? 'https://trends.google.com/trending/rss';
        $cutoff = CarbonImmutable::now()->subHours(24);

        $candidates = [];
        $seenInFeed = [];

        foreach ($xml->channel->item as $item) {
            $title = trim((string) ($item->title ?? ''));

            if ($title === '') {
                continue;
            }

            $normalizedKey = Str::lower($title);

            if (isset($seenInFeed[$normalizedKey]) || isset($existingTopics[$normalizedKey])) {
                continue;
            }

            $seenInFeed[$normalizedKey] = true;

            $ht = $item->children($htNamespace);
            $approxTraffic = trim((string) ($ht->approx_traffic ?? ''));
            $pubDate = trim((string) ($item->pubDate ?? ''));
            $parsedTimestamp = $this->parsePubDateTimestamp($pubDate);

            $newsItems = [];

            if (isset($ht->news_item)) {
                foreach ($ht->news_item as $newsItem) {
                    $newsUrl = trim((string) ($newsItem->news_item_url ?? ''));
                    $newsTitle = trim((string) ($newsItem->news_item_title ?? ''));
                    $newsSource = trim((string) ($newsItem->news_item_source ?? ''));

                    if ($newsUrl === '' || filter_var($newsUrl, FILTER_VALIDATE_URL) === false) {
                        continue;
                    }

                    $scheme = Str::lower((string) parse_url($newsUrl, PHP_URL_SCHEME));
                    if (! in_array($scheme, ['http', 'https'], true)) {
                        continue;
                    }

                    $newsItems[] = [
                        'title' => $newsTitle !== '' ? Str::limit($newsTitle, 200, '') : $title,
                        'url' => $newsUrl,
                        'source' => $newsSource !== '' ? Str::limit($newsSource, 120, '') : (string) parse_url($newsUrl, PHP_URL_HOST),
                    ];

                    if (count($newsItems) >= 5) {
                        break;
                    }
                }
            }

            $candidates[] = [
                'title' => Str::limit($title, 200, ''),
                'approx_traffic' => $approxTraffic !== '' ? $approxTraffic : null,
                'pub_date' => $pubDate !== '' ? $pubDate : null,
                'news_items' => $newsItems,
                '_traffic_score' => $this->parseTrafficScore($approxTraffic),
                '_has_news' => $newsItems !== [] ? 1 : 0,
                '_timestamp' => $parsedTimestamp ?? 0,
                '_is_last_24h' => $parsedTimestamp !== null && $parsedTimestamp >= $cutoff->getTimestamp(),
            ];
        }

        // Prefer trends strictly within the last 24 hours when the feed contains them.
        $last24h = array_values(array_filter($candidates, static fn (array $row): bool => $row['_is_last_24h']));
        if ($last24h !== []) {
            $candidates = $last24h;
        }

        // Match the Google Trends dashboard closer: items with supporting news first,
        // then highest search volume, then newest timestamp.
        usort($candidates, static function (array $a, array $b): int {
            return ($b['_has_news'] <=> $a['_has_news'])
                ?: ($b['_traffic_score'] <=> $a['_traffic_score'])
                ?: ($b['_timestamp'] <=> $a['_timestamp']);
        });

        // Deduplicate near-identical topics (e.g. multiple "gempa" variants or shared news URLs).
        $selected = [];
        $selectedTokens = array_map(fn (string $topic): array => $this->extractKeywords($topic), $recentTopics);
        $selectedUrls = [];

        foreach ($candidates as $candidate) {
            $tokens = $this->extractKeywords($candidate['title']);
            $urls = array_map(
                fn (array $item): string => $this->normalizeUrlForCompare($item['url']),
                $candidate['news_items'],
            );

            if ($this->isDuplicateCluster($tokens, $urls, $selectedTokens, $selectedUrls)) {
                continue;
            }

            $selectedTokens[] = $tokens;
            foreach ($urls as $url) {
                $selectedUrls[$url] = true;
            }

            $selected[] = [
                'title' => $candidate['title'],
                'approx_traffic' => $candidate['approx_traffic'],
                'pub_date' => $candidate['pub_date'],
                'news_items' => $candidate['news_items'],
            ];

            if (count($selected) >= $boundedLimit) {
                break;
            }
        }

        return $selected;
    }

    /**
     * {@inheritDoc}
     */
    public function hasExistingArticleForTopic(string $topic): bool
    {
        $normalized = Str::lower(trim($topic));

        if ($normalized === '') {
            return false;
        }

        return Article::withTrashed()
            ->whereRaw('LOWER(ai_trend_topic) = ?', [$normalized])
            ->exists();
    }

    /**
     * Parse human-readable Google Trends approx_traffic (e.g. "2000+", "50K+", "1M+") into an integer score.
     */
    private function parseTrafficScore(string $traffic): int
    {
        $cleaned = strtoupper(trim(str_replace([',', ' ', '+'], '', $traffic)));

        if ($cleaned === '') {
            return 0;
        }

        if (preg_match('/^(\d+(?:\.\d+)?)([KM]?)$/', $cleaned, $matches) !== 1) {
            return (int) preg_replace('/\D/', '', $cleaned);
        }

        $number = (float) $matches[1];
        $multiplier = match ($matches[2]) {
            'K' => 1_000,
            'M' => 1_000_000,
            default => 1,
        };

        return (int) round($number * $multiplier);
    }

    /**
     * Safely parse an RSS pubDate string into a Unix timestamp.
     */
    private function parsePubDateTimestamp(string $pubDate): ?int
    {
        if ($pubDate === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($pubDate)->getTimestamp();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Extract meaningful lowercase keywords for topic similarity checks.
     *
     * @return list<string>
     */
    private function extractKeywords(string $topic): array
    {
        $plain = Str::lower(Str::ascii($topic));
        $plain = (string) preg_replace('/[^a-z0-9\s]+/', ' ', $plain);
        $parts = preg_split('/\s+/', trim($plain), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $keywords = [];
        foreach ($parts as $word) {
            if (strlen($word) < 3 || in_array($word, self::STOPWORDS, true)) {
                continue;
            }

            $keywords[$word] = true;
        }

        return array_keys($keywords);
    }

    /**
     * Normalize a news URL by stripping query parameters and fragments for cluster matching.
     */
    private function normalizeUrlForCompare(string $url): string
    {
        $host = Str::lower((string) parse_url($url, PHP_URL_HOST));
        $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');

        return $host.$path;
    }

    /**
     * Check whether a candidate topic overlaps heavily with an already-selected or recent 24h topic.
     *
     * @param  list<string>  $tokens
     * @param  list<string>  $urls
     * @param  list<list<string>>  $selectedTokens
     * @param  array<string, true>  $selectedUrls
     */
    private function isDuplicateCluster(array $tokens, array $urls, array $selectedTokens, array $selectedUrls): bool
    {
        foreach ($urls as $url) {
            if ($url !== '' && isset($selectedUrls[$url])) {
                return true;
            }
        }

        if ($tokens === []) {
            return false;
        }

        foreach ($selectedTokens as $existing) {
            if ($existing === []) {
                continue;
            }

            $shared = count(array_intersect($tokens, $existing));
            if ($shared === 0) {
                continue;
            }

            $minCount = min(count($tokens), count($existing));
            if ($shared >= 2 || ($shared / $minCount) >= 0.5) {
                return true;
            }
        }

        return false;
    }
}
