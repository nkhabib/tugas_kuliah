<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'recaptcha' => [
        'enabled' => filter_var(env('RECAPTCHA_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'site_key' => env('RECAPTCHA_SITE_KEY'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY'),
        'verify_url' => env('RECAPTCHA_VERIFY_URL', 'https://www.google.com/recaptcha/api/siteverify'),
    ],

    'google' => [
        'enabled' => filter_var(env('GOOGLE_LOGIN_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'github' => [
        'enabled' => filter_var(env('GITHUB_LOGIN_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'client_id' => env('GITHUB_CLIENT_ID'),
        'client_secret' => env('GITHUB_CLIENT_SECRET'),
        'redirect' => env('GITHUB_REDIRECT_URI'),
    ],

    'discord' => [
        'enabled' => filter_var(env('DISCORD_LOGIN_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'client_id' => env('DISCORD_CLIENT_ID'),
        'client_secret' => env('DISCORD_CLIENT_SECRET'),
        'redirect' => env('DISCORD_REDIRECT_URI'),
    ],

    'linkedin-openid' => [
        'enabled' => filter_var(env('LINKEDIN_LOGIN_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'redirect' => env('LINKEDIN_REDIRECT_URI'),
    ],

    'facebook' => [
        'enabled' => filter_var(env('FACEBOOK_LOGIN_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI'),
    ],

    'instagram' => [
        'enabled' => filter_var(env('INSTAGRAM_LOGIN_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'client_id' => env('INSTAGRAM_CLIENT_ID'),
        'client_secret' => env('INSTAGRAM_CLIENT_SECRET'),
        'redirect' => env('INSTAGRAM_REDIRECT_URI'),
    ],

    'gemini' => [
        'enabled' => filter_var(env('GEMINI_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'api_key' => env('GEMINI_API_KEY'),
        'api_keys' => array_values(array_filter(array_map(
            static fn (mixed $key): string => trim((string) $key),
            [
                env('GEMINI_API_KEY'),
                env('GEMINI_API_KEY2'),
                env('GEMINI_API_KEY3'),
                env('GEMINI_API_KEY4'),
                env('GEMINI_API_KEY5'),
                env('GEMINI_API_KEY6'),
            ],
        ), static fn (string $key): bool => $key !== '')),
        'base_url' => rtrim((string) env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'), '/'),
        'api_revision' => env('GEMINI_API_REVISION', '2026-05-20'),
        'model' => env('GEMINI_MODEL', 'gemini-3.6-flash'),
        'image_model' => env('GEMINI_IMAGE_MODEL', 'gemini-nano-banana-2.1'),
        'thinking_level' => env('GEMINI_THINKING_LEVEL', 'low'),
        'use_search_grounding' => filter_var(env('GEMINI_USE_SEARCH_GROUNDING', true), FILTER_VALIDATE_BOOLEAN),
        'timeout' => max(15, (int) env('GEMINI_TIMEOUT', 120)),
    ],

    'telegram' => [
        'enabled' => filter_var(env('TELEGRAM_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        'timeout' => max(5, (int) env('TELEGRAM_TIMEOUT', 10)),
    ],

    'cloudflare_ai' => [
        'enabled' => filter_var(env('CLOUDFLARE_AI_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
        'api_token' => env('CLOUDFLARE_AI_TOKEN'),
        'image_model' => env('CLOUDFLARE_AI_IMAGE_MODEL', '@cf/black-forest-labs/flux-1-schnell'),
        'steps' => max(1, min(8, (int) env('CLOUDFLARE_AI_IMAGE_STEPS', 4))),
        'timeout' => max(15, (int) env('CLOUDFLARE_AI_TIMEOUT', 90)),
    ],

    'google_trends' => [
        'rss_url' => env('GOOGLE_TRENDS_RSS_URL', 'https://trends.google.com/trending/rss?geo=ID'),
        'daily_limit' => max(1, min(10, (int) env('AI_TRENDS_DAILY_LIMIT', 5))),
        'author_id' => env('AI_TRENDS_AUTHOR_ID'),
        'job_delay_seconds' => max(0, (int) env('AI_TRENDS_JOB_DELAY_SECONDS', 30)),
        'timeout' => max(5, (int) env('GOOGLE_TRENDS_TIMEOUT', 20)),
    ],

];
