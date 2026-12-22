<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ArticleMediaRequest;
use App\Services\Article\ArticleContract;
use DateTimeImmutable;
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
        $filename = (string) $request->validated('filename');
        $resolved = $this->articleService->resolveInlineImage($filename);

        abort_if($resolved === null, 404);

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
