<?php

namespace App\Support;

use App\Models\Article;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class TelegramNotifier
{
    /**
     * Send an HTML-formatted message to the configured Telegram chat without throwing on failures.
     */
    public static function send(string $htmlMessage): bool
    {
        if (! (bool) config('services.telegram.enabled', true)) {
            return false;
        }

        $botToken = trim((string) config('services.telegram.bot_token', ''));
        $chatId = trim((string) config('services.telegram.chat_id', ''));

        if ($botToken === '' || $chatId === '') {
            return false;
        }

        $timeout = max(5, (int) config('services.telegram.timeout', 10));

        try {
            $response = Http::withOptions(['force_ip_resolve' => 'v4'])
                ->connectTimeout(10)
                ->timeout($timeout)
                ->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $htmlMessage,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ]);

            if (! $response->successful()) {
                Log::channel('article_ai_generate')->warning('Failed to send Telegram notification.', [
                    'status' => $response->status(),
                    'description' => Str::limit((string) ($response->json('description') ?? ''), 200),
                ]);

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            // Never leak bot token URL inside logs.
            Log::channel('article_ai_generate')->warning('Telegram notification request threw an error.', [
                'exception' => $exception::class,
                'error' => Str::limit(str_replace($botToken, '[REDACTED]', $exception->getMessage()), 240),
            ]);

            return false;
        }
    }

    /**
     * Notify Telegram when an AI trending article is successfully created.
     */
    public static function sendTrendArticleSuccess(
        Article $article,
        string $topic,
        string $imageProvider,
        int $sourcesCount,
    ): bool {
        $categoryNames = $article->categories->pluck('name')->filter()->implode(', ');
        $categoryLabel = $categoryNames !== '' ? $categoryNames : '-';

        $environment = self::environmentLabel();

        $lines = [
            '<b>Artikel AI Berhasil Dibuat</b>',
            '',
            '<b>Environment:</b> '.e($environment),
            '<b>Judul:</b> '.e($article->title),
            '<b>Topik Tren:</b> '.e($topic),
            '<b>Kategori:</b> '.e($categoryLabel),
            '<b>Provider Gambar:</b> '.e($imageProvider),
            '<b>Jumlah Sumber:</b> '.$sourcesCount,
            '<b>Status:</b> Menunggu Review (ID #'.$article->id.')',
        ];

        return self::send(implode("\n", $lines));
    }

    /**
     * Notify Telegram when generating an AI trending article fails across all keys.
     */
    public static function sendTrendArticleFailure(string $topic, string $errorMessage): bool
    {
        $safeError = Str::limit(trim($errorMessage), 500);
        $environment = self::environmentLabel();

        $lines = [
            '<b>Gagal Membuat Artikel AI</b>',
            '',
            '<b>Environment:</b> '.e($environment),
            '<b>Topik Tren:</b> '.e($topic),
            '<b>Alasan:</b> '.e($safeError),
            '',
            '<i>Periksa log harian: storage/logs/article_ai_generate-*.log</i>',
        ];

        return self::send(implode("\n", $lines));
    }

    /**
     * Map APP_ENV into a readable environment label for Telegram alerts.
     */
    private static function environmentLabel(): string
    {
        $env = strtolower(trim((string) config('app.env', 'production')));

        return match ($env) {
            'local' => 'Local',
            'production' => 'Live Server',
            'staging' => 'Staging',
            'testing' => 'Testing',
            default => strtoupper($env),
        };
    }
}
