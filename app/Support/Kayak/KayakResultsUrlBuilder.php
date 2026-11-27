<?php

declare(strict_types=1);

namespace App\Support\Kayak;

/**
 * Builds the Kayak results-page URL that the scraping provider is asked to
 * render. Kayak itself is never called directly by this application.
 */
final class KayakResultsUrlBuilder
{
    private const BASE_URL = 'https://www.kayak.com';

    private const RESULTS_QUERY = 'ucs=n8pldp&sort=bestflight_a';

    public function build(
        string $origin,
        string $destination,
        string $departureDate,
        string $returnDate,
    ): string {
        $route = strtoupper($origin).'-'.strtoupper($destination);
        $path = sprintf('/flights/%s/%s/%s', $route, $departureDate, $returnDate);

        return self::BASE_URL.$path.'?'.self::RESULTS_QUERY;
    }
}
