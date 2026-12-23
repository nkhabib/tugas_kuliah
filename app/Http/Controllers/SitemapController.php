<?php

namespace App\Http\Controllers;

use App\Http\Requests\SitemapRequest;
use App\Services\Sitemap\SitemapContract;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __construct(
        private readonly SitemapContract $sitemapService,
    ) {}

    /**
     * Serve the dynamic XML sitemap for search engine crawlers.
     */
    public function index(SitemapRequest $request): Response
    {
        $request->validated();

        $xml = $this->sitemapService->generateXml();

        $response = response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }

    /**
     * Serve the dynamic robots.txt file referencing the live sitemap URL.
     */
    public function robots(SitemapRequest $request): Response
    {
        $request->validated();

        $content = $this->sitemapService->generateRobotsTxt();

        $response = response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }
}
