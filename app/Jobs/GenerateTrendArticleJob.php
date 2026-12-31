<?php

namespace App\Jobs;

use App\Services\AiArticle\AiArticleContract;
use App\Services\AiArticle\GoogleTrendsContract;
use App\Support\ErrorLogger;
use App\Support\TelegramNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateTrendArticleJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [60, 180];

    public int $timeout = 180;

    /**
     * Create a new job instance.
     *
     * @param  array{
     *     title: string,
     *     approx_traffic?: string|null,
     *     pub_date?: string|null,
     *     news_items?: list<array{title: string, url: string, source: string}>,
     * }  $topic
     */
    public function __construct(
        public readonly array $topic,
    ) {
        $this->onQueue('ai-articles');
    }

    /**
     * Execute the job.
     */
    public function handle(
        GoogleTrendsContract $trendsService,
        AiArticleContract $aiArticleService,
    ): void {
        $topicTitle = trim((string) ($this->topic['title'] ?? ''));

        if ($topicTitle === '' || $trendsService->hasExistingArticleForTopic($topicTitle)) {
            Log::channel('article_ai_generate')->info('Skipping trend article generation because topic is empty or already exists.', [
                'topic' => $topicTitle,
            ]);

            return;
        }

        $result = $aiArticleService->generateFromTrendTopic($this->topic);

        Log::channel('article_ai_generate')->info('Generated AI article from Google Trends topic.', [
            'article_id' => $result['article']->id,
            'topic' => $topicTitle,
            'image_provider' => $result['image_provider'],
            'sources_count' => $result['sources_count'],
        ]);

        TelegramNotifier::sendTrendArticleSuccess(
            $result['article'],
            $topicTitle,
            $result['image_provider'],
            $result['sources_count'],
        );
    }

    /**
     * Handle a job failure.
     */
    public function failed(?Throwable $exception): void
    {
        if ($exception === null) {
            return;
        }

        $topicTitle = (string) ($this->topic['title'] ?? '');

        ErrorLogger::log($exception, __METHOD__, [
            'topic' => $topicTitle,
        ], channel: 'article_ai_generate');

        TelegramNotifier::sendTrendArticleFailure($topicTitle, $exception->getMessage());
    }
}
