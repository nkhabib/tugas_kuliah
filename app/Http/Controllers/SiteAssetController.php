<?php

namespace App\Http\Controllers;

use App\Http\Requests\SiteAssetRequest;
use App\Services\SiteSetting\SiteSettingContract;
use App\Support\ErrorLogger;
use DateTimeImmutable;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SiteAssetController extends Controller
{
    public function __construct(
        private readonly SiteSettingContract $siteSettingService,
    ) {}

    /**
     * Stream a website branding asset (logo, dark logo, or icon) from private storage.
     */
    public function show(SiteAssetRequest $request): BinaryFileResponse
    {
        return ErrorLogger::run(
            callback: function () use ($request): BinaryFileResponse {
                $asset = (string) $request->validated('asset');
                $resolved = $this->siteSettingService->resolveAsset($asset);

                abort_if($resolved === null, 404);

                $response = response()->file($resolved['path'], [
                    'Content-Type' => $resolved['mime'],
                    'X-Content-Type-Options' => 'nosniff',
                ]);

                $response->setPublic();
                $response->setMaxAge(86400);
                $response->setEtag($resolved['etag']);
                $response->setLastModified((new DateTimeImmutable)->setTimestamp($resolved['last_modified']));
                $response->isNotModified($request);

                return $response;
            },
            onError: static fn () => abort(500, 'Gagal memuat aset website.'),
            function: __METHOD__,
        );
    }
}
