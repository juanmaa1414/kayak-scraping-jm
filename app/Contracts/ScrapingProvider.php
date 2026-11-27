<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Fetches the raw HTML of a target page through an external scraping proxy.
 *
 * Implementations are responsible for provider authentication, transport and
 * translating provider-side failures into the typed scraping exception family.
 */
interface ScrapingProvider
{
    /**
     * @param string $url The target page URL to render and return.
     *
     * @throws \App\Exceptions\Scraping\ScrapingException
     */
    public function fetchHtml(string $url): string;
}
