<?php

namespace App\Http\Controllers;

use App\Http\Requests\PublicArticleCoverRequest;
use App\Http\Requests\PublicArticleMediaRequest;
use App\Models\Article;
use App\Services\Article\ArticleContract;
use App\Support\ErrorLogger;
use DateTimeImmutable;
use Illuminate\Http\Request;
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
                abort_unless($article->isPubliclyVisible(), 404);

                $resolved = $this->articleService->resolveCoverImage($article);

                abort_if($resolved === null, 404);

                return $this->streamPublicImage($request, $resolved);
            },
            onError: static fn () => abort(500, 'Gagal memuat gambar sampul artikel.'),
            function: __METHOD__,
        );
    }

    /**
     * Stream an inline image only if the parent article is publicly visible and references that filename.
     */
    public function media(PublicArticleMediaRequest $request, Article $article): BinaryFileResponse
    {
        return ErrorLogger::run(
            callback: function () use ($request, $article): BinaryFileResponse {
                abort_unless($article->isPubliclyVisible(), 404);

                $filename = (string) $request->validated('filename');
                $referencedFilenames = Article::extractInlineImageFilenames((string) $article->content);

                abort_unless(in_array($filename, $referencedFilenames, true), 404);

                $resolved = $this->articleService->resolveInlineImage($filename);

                abort_if($resolved === null, 404);

                return $this->streamPublicImage($request, $resolved);
            },
            onError: static fn () => abort(500, 'Gagal memuat gambar artikel.'),
            function: __METHOD__,
        );
    }

    /**
     * Build a hardened public image response with strict CSP/nosniff headers and ETag caching.
     *
     * @param  array{path: string, mime: string, last_modified: int, etag: string}  $resolved
     */
    private function streamPublicImage(Request $request, array $resolved): BinaryFileResponse
    {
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
    }
}
