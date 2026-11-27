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
use Illuminate\Support\Facades\Log;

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

    public const CACHE_HIT_EVENT = 'flights.cache_hit';

    public const CACHE_MISS_EVENT = 'flights.cache_miss';

    public const SCRAPE_SUCCEEDED_EVENT = 'flights.scrape_succeeded';

    public function __construct(
        private readonly ScrapingProvider $provider,
        private readonly KayakHtmlParser $parser,
        private readonly KayakResultsUrlBuilder $urlBuilder,
    ) {}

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
            Log::info(self::CACHE_HIT_EVENT, ['cache_key' => $cacheKey]);

            return $cachedPayload;
        }

        Log::info(self::CACHE_MISS_EVENT, ['cache_key' => $cacheKey]);

        $startedAt = hrtime(true);
        $payload = $this->scrape($criteria)->toArray();

        Log::info(self::SCRAPE_SUCCEEDED_EVENT, [
            'cache_key' => $cacheKey,
            'flight_count' => count($payload['flights']),
            'duration_ms' => $this->elapsedMilliseconds($startedAt),
        ]);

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

    private function elapsedMilliseconds(int $startedAt): float
    {
        return (hrtime(true) - $startedAt) / 1_000_000;
    }
}
