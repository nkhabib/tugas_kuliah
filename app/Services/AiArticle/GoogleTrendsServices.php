<?php

namespace App\Services\AiArticle;

use App\Models\Article;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SimpleXMLElement;

class GoogleTrendsServices implements GoogleTrendsContract
{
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

        $namespaces = $xml->getNamespaces(true);
        $htNamespace = $namespaces['ht'] ?? 'https://trends.google.com/trending/rss';

        $topics = [];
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

            $topics[] = [
                'title' => Str::limit($title, 200, ''),
                'approx_traffic' => $approxTraffic !== '' ? $approxTraffic : null,
                'pub_date' => $pubDate !== '' ? $pubDate : null,
                'news_items' => $newsItems,
            ];

            if (count($topics) >= $boundedLimit) {
                break;
            }
        }

        return $topics;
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
}
