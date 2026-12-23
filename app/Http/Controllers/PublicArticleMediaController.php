<?php

namespace App\Http\Controllers;

use App\Enums\ArticleStatus;
use App\Http\Requests\PublicArticleCoverRequest;
use App\Models\Article;
use App\Services\Article\ArticleContract;
use App\Support\ErrorLogger;
use DateTimeImmutable;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicArticleMediaController extends Controller
{
    public function __construct(
        private readonly ArticleContract $articleService,
    ) {}

    /**
     * Stream the featured cover image for a publicly published article with strict security headers.
     */
    public function cover(PublicArticleCoverRequest $request, Article $article): BinaryFileResponse
    {
        return ErrorLogger::run(
            callback: function () use ($request, $article): BinaryFileResponse {
                $isPubliclyVisible = ! $article->trashed()
                    && $article->status === ArticleStatus::Published
                    && ($article->published_at === null || $article->published_at->lessThanOrEqualTo(now()));

                abort_unless($isPubliclyVisible, 404);

                $resolved = $this->articleService->resolveCoverImage($article);

                abort_if($resolved === null, 404);

                $response = response()->file($resolved['path'], [
                    'Content-Type' => $resolved['mime'],
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Security-Policy' => "default-src 'none'; img-src 'self'; sandbox",
                ]);

                $response->setPublic();
                $response->setMaxAge(3600);
                $response->setEtag($resolved['etag']);
                $response->setLastModified((new DateTimeImmutable)->setTimestamp($resolved['last_modified']));
                $response->isNotModified($request);

                return $response;
            },
            onError: static fn () => abort(500, 'Gagal memuat gambar sampul artikel.'),
            function: __METHOD__,
        );
    }
}
