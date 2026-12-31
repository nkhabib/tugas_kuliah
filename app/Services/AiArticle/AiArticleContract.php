<?php

namespace App\Services\AiArticle;

use App\Models\Article;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(AiArticleServices::class)]
interface AiArticleContract
{
    /**
     * Generate an original Indonesian article from a Google Trends topic with a cover image
     * and at least one inline content image (Gemini first, automatic fallback to Cloudflare Workers AI),
     * saving it with Pending Review status.
     *
     * @param  array{
     *     title: string,
     *     approx_traffic?: string|null,
     *     pub_date?: string|null,
     *     news_items?: list<array{title: string, url: string, source: string}>,
     * }  $topic
     * @return array{
     *     article: Article,
     *     cover_filename: string,
     *     inline_filename: string,
     *     image_provider: string,
     *     sources_count: int,
     * }
     */
    public function generateFromTrendTopic(array $topic, ?User $author = null): array;
}
