<?php

declare(strict_types=1);

namespace App\Services\Flights;

use App\Contracts\ScrapingProvider;
use App\DTOs\FlightSearchCriteria;
use App\DTOs\FlightsResult;
use App\Services\Parsing\KayakHtmlParser;
use App\Support\Kayak\KayakResultsUrlBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Coordinates one flight search: cache lookup, upstream scrape, parse, cache
 * store and last-successful-scrape tracking.
 *
 * A cache miss (or an expired entry) always scrapes; an expired entry is
 * never served, so a failed re-scrape surfaces as a provider failure.
 */
final class FlightsService
{
    public const LAST_SCRAPE_KEY = 'flights:last_scrape_at';

    public function __construct(
        private readonly ScrapingProvider $provider,
        private readonly KayakHtmlParser $parser,
        private readonly KayakResultsUrlBuilder $urlBuilder,
    ) {
    }

    /**
     * @return array{flights: list<array{
     *     price: int|float,
     *     currency: string,
     *     origin: array{code: string, city: string},
     *     destination: array{code: string, city: string},
     *     departure: string,
     *     arrival: string,
     *     durationInMinutes: int,
     *     stopCount: int,
     *     flightNumber: string|null,
     *     marketingCarrier: array{code: string, name: string},
     *     operatingCarrier: array{code: string, name: string}
     * }>}
     */
    public function search(FlightSearchCriteria $criteria): array
    {
        $cacheKey = $criteria->cacheKey();
        $cachedPayload = Cache::get($cacheKey);

        if (is_array($cachedPayload)) {
            return $cachedPayload;
        }

        $payload = $this->scrape($criteria)->toArray();

        $cacheTtlSeconds = (int) config('flights.cache_ttl_seconds');
        Cache::put($cacheKey, $payload, $cacheTtlSeconds);
        Cache::forever(self::LAST_SCRAPE_KEY, CarbonImmutable::now()->getTimestamp());

        return $payload;
    }

    private function scrape(FlightSearchCriteria $criteria): FlightsResult
    {
        $url = $this->urlBuilder->build(
            origin: $criteria->origin,
            destination: $criteria->destination,
            departureDate: $criteria->departureDate,
            returnDate: $criteria->returnDate,
        );

        $html = $this->provider->fetchHtml($url);

        return $this->parser->parse($html);
    }
}
