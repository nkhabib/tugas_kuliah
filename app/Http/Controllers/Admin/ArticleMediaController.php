<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ArticleCoverRequest;
use App\Http\Requests\Admin\ArticleMediaRequest;
use App\Http\Requests\Admin\StoreArticleMediaRequest;
use App\Models\Article;
use App\Services\Article\ArticleContract;
use App\Support\ErrorLogger;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ArticleMediaController extends Controller
{
    public function __construct(
        private readonly ArticleContract $articleService,
    ) {}

    /**
     * Upload and store a validated inline image from CKEditor 5 on private filesystem storage.
     */
    public function store(StoreArticleMediaRequest $request): JsonResponse
    {
        return ErrorLogger::run(
            callback: function () use ($request): JsonResponse {
                /** @var UploadedFile $file */
                $file = $request->file('upload');
                $stored = $this->articleService->storeInlineImage($file);

                return response()->json([
                    'url' => $stored['url'],
                    'filename' => $stored['filename'],
                ], 201);
            },
            onDomainError: static fn (InvalidArgumentException $exception): JsonResponse => response()->json([
                'error' => ['message' => $exception->getMessage()],
            ], 422),
            onError: static fn (): JsonResponse => response()->json([
                'error' => ['message' => 'Terjadi kesalahan sistem saat mengunggah gambar.'],
            ], 500),
            function: __METHOD__,
        );
    }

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
