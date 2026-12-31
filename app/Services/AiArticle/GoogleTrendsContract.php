<?php

namespace App\Services\AiArticle;

use Illuminate\Container\Attributes\Bind;

#[Bind(GoogleTrendsServices::class)]
interface GoogleTrendsContract
{
    /**
     * Fetch up to $limit unique trending topics in Indonesia from the last 24 hours
     * that have not yet been turned into an AI-generated article.
     *
     * @return list<array{
     *     title: string,
     *     approx_traffic: string|null,
     *     pub_date: string|null,
     *     news_items: list<array{title: string, url: string, source: string}>,
     * }>
     */
    public function fetchFreshTopics(int $limit = 5): array;

    /**
     * Determine whether an article has already been generated for the given trend topic.
     */
    public function hasExistingArticleForTopic(string $topic): bool;
}
