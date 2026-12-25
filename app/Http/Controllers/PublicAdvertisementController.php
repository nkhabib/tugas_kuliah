<?php

namespace App\Http\Controllers;

use App\Enums\UserPermission;
use App\Http\Requests\AdAssetRequest;
use App\Http\Requests\AdClickRequest;
use App\Models\Advertisement;
use App\Services\Advertisement\AdvertisementContract;
use App\Support\ErrorLogger;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicAdvertisementController extends Controller
{
    public function __construct(
        private readonly AdvertisementContract $advertisementService,
    ) {}

    /**
     * Stream an advertisement banner image from private disk with strict security headers.
     * Inactive banners are visible only to authorized administrators for previewing.
     */
    public function banner(AdAssetRequest $request, Advertisement $advertisement): BinaryFileResponse
    {
        return ErrorLogger::run(
            callback: function () use ($request, $advertisement): BinaryFileResponse {
                $request->validated();

                $canPreview = Auth::user()?->can(UserPermission::ViewAds->value) ?? false;

                abort_unless($advertisement->isCurrentlyLive() || $canPreview, 404);

                $resolved = $this->advertisementService->resolveBannerImage($advertisement);

                abort_if($resolved === null, 404);

                $response = response()->file($resolved['path'], [
                    'Content-Type' => $resolved['mime'],
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Security-Policy' => "default-src 'none'; img-src 'self'; sandbox",
                ]);

                if ($advertisement->isCurrentlyLive()) {
                    $response->setPublic();
                    $response->setMaxAge(3600);
                } else {
                    $response->setPrivate();
                    $response->setMaxAge(0);
                }

                $response->setEtag($resolved['etag']);
                $response->setLastModified((new DateTimeImmutable)->setTimestamp($resolved['last_modified']));
                $response->isNotModified($request);

                return $response;
            },
            onError: static fn () => abort(500, 'Gagal memuat banner iklan.'),
            function: __METHOD__,
        );
    }

    /**
     * Record a click for a live advertisement and redirect safely to its destination URL.
     */
    public function click(AdClickRequest $request, Advertisement $advertisement): RedirectResponse
    {
        return ErrorLogger::run(
            callback: function () use ($request, $advertisement): RedirectResponse {
                $request->validated();

                $targetUrl = $this->advertisementService->recordClick($advertisement);

                abort_if($targetUrl === null, 404);

                return redirect()->away($targetUrl, 302, [
                    'Cache-Control' => 'no-store, no-cache, must-revalidate',
                    'X-Robots-Tag' => 'noindex, nofollow',
                ]);
            },
            onError: static fn () => abort(500, 'Gagal membuka tautan iklan.'),
            function: __METHOD__,
        );
    }
}
