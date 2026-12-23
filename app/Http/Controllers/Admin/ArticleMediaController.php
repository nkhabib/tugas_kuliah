<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ArticleCoverRequest;
use App\Http\Requests\Admin\ArticleMediaRequest;
use App\Models\Article;
use App\Services\Article\ArticleContract;
use App\Support\ErrorLogger;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ArticleMediaController extends Controller
{
    public function __construct(
        private readonly ArticleContract $articleService,
    ) {}

    /**
     * Stream a validated inline article image from private filesystem storage.
     */
    public function show(ArticleMediaRequest $request): BinaryFileResponse
    {
        return ErrorLogger::run(
            callback: function () use ($request): BinaryFileResponse {
                $filename = (string) $request->validated('filename');
                $resolved = $this->articleService->resolveInlineImage($filename);

                abort_if($resolved === null, 404);

                return $this->streamPrivateImage($request, $resolved);
            },
            onError: static fn () => abort(500, 'Gagal memuat media artikel.'),
            function: __METHOD__,
        );
    }

    /**
     * Stream an article's private featured cover image after ArticlePolicy authorization.
     */
    public function cover(ArticleCoverRequest $request, Article $article): BinaryFileResponse
    {
        return ErrorLogger::run(
            callback: function () use ($request, $article): BinaryFileResponse {
                $resolved = $this->articleService->resolveCoverImage($article);

                abort_if($resolved === null, 404);

                return $this->streamPrivateImage($request, $resolved);
            },
            onError: static fn () => abort(500, 'Gagal memuat gambar sampul artikel.'),
            function: __METHOD__,
        );
    }

    /**
     * Build a hardened private image response with strict headers and ETag caching.
     *
     * @param  array{path: string, mime: string, last_modified: int, etag: string}  $resolved
     */
    private function streamPrivateImage(Request $request, array $resolved): BinaryFileResponse
    {
        $response = response()->file($resolved['path'], [
            'Content-Type' => $resolved['mime'],
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; sandbox",
        ]);

        $response->setPrivate();
        $response->setMaxAge(3600);
        $response->setEtag($resolved['etag']);
        $response->setLastModified((new DateTimeImmutable)->setTimestamp($resolved['last_modified']));
        $response->isNotModified($request);

        return $response;
    }
}
