<?php

namespace App\Services\Sitemap;

use Illuminate\Container\Attributes\Bind;

#[Bind(SitemapServices::class)]
interface SitemapContract
{
    /**
     * Build the list of public URL entries to include in sitemap.xml.
     *
     * @return list<array{loc: string, lastmod: ?string, changefreq: string, priority: string}>
     */
    public function getEntries(): array;

    /**
     * Render the public sitemap as valid UTF-8 Sitemap 0.9 XML.
     */
    public function generateXml(): string;

    /**
     * Render dynamic robots.txt content pointing crawlers to sitemap.xml.
     */
    public function generateRobotsTxt(): string;
}
