<?php

declare(strict_types=1);

use App\DTOs\FlightSearchCriteria;
use App\Exceptions\Scraping\ProviderHttpException;
use App\Services\Flights\FlightsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    Cache::flush();
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('scrapes once and serves the second identical search from the cache', function (): void {
    // Having a provider that answers with a valid results page.
    Http::fake([
        '*' => Http::response(kayakFixtureHtml('results-valid.html'), 200),
    ]);

    $criteria = new FlightSearchCriteria(
        origin: 'AGP',
        destination: 'MAD',
        departureDate: '2027-03-12',
        returnDate: '2027-03-15',
    );

    $service = app(FlightsService::class);
    Log::spy();

    // When the same search is performed twice.
    $first = $service->search($criteria);
    $second = $service->search($criteria);

    // Then both responses are identical and upstream was called only once.
    expect($first)->toBe($second);
    Http::assertSentCount(1);

    // And the normalized response and last successful scrape are cached.
    expect(Cache::has($criteria->cacheKey()))->toBeTrue()
        ->and(Cache::get($criteria->cacheKey())['flights'])->toBeArray()->toHaveCount(8)
        ->and(Cache::get(FlightsService::LAST_SCRAPE_KEY))->toBeInt();

    // And the miss, the scrape result and the cache hit leave an INFO trail.
    Log::shouldHaveReceived('info')
        ->withArgs(function (string $message, array $context) use ($criteria): bool {
            return $message === FlightsService::CACHE_MISS_EVENT
                && $context['cache_key'] === $criteria->cacheKey();
        })
        ->once();

    Log::shouldHaveReceived('info')
        ->withArgs(function (string $message, array $context) use ($criteria): bool {
            return $message === FlightsService::SCRAPE_SUCCEEDED_EVENT
                && $context['cache_key'] === $criteria->cacheKey()
                && $context['flight_count'] === 8
                && is_float($context['duration_ms']);
        })
        ->once();

    Log::shouldHaveReceived('info')
        ->withArgs(function (string $message, array $context) use ($criteria): bool {
            return $message === FlightsService::CACHE_HIT_EVENT
                && $context['cache_key'] === $criteria->cacheKey();
        })
        ->once();
});

it('caches different parameter sets separately', function (): void {
    // Having a provider that always returns a valid page.
    Http::fake([
        '*' => Http::response(kayakFixtureHtml('results-valid.html'), 200),
    ]);

    $service = app(FlightsService::class);
    $malagaToMadrid = new FlightSearchCriteria('AGP', 'MAD', '2027-03-12', '2027-03-15');
    $malagaToBarcelona = new FlightSearchCriteria('AGP', 'BCN', '2027-03-12', '2027-03-15');

    // When two different searches are performed.
    $service->search($malagaToMadrid);
    $service->search($malagaToBarcelona);

    // Then each one triggered its own upstream scrape.
    Http::assertSentCount(2);
});

it('does not record a successful scrape when the provider fails', function (): void {
    // Having a provider that fails on every attempt.
    Http::fake([
        '*' => Http::response('upstream down', 503),
    ]);

    $criteria = new FlightSearchCriteria('AGP', 'MAD', '2027-03-12', '2027-03-15');
    $service = app(FlightsService::class);

    // When the search is attempted.
    // Then the typed provider failure propagates and the success marker is untouched.
    expect(fn () => $service->search($criteria))
        ->toThrow(ProviderHttpException::class);

    expect(Cache::get(FlightsService::LAST_SCRAPE_KEY))->toBeNull();
});

it('re-scrapes and refreshes the entry once the cache ttl expires', function (): void {
    // Having a provider that answers two scrapes with a valid results page.
    Http::fakeSequence()
        ->push(kayakFixtureHtml('results-valid.html'), 200)
        ->push(kayakFixtureHtml('results-valid.html'), 200);

    $criteria = new FlightSearchCriteria('AGP', 'MAD', '2027-03-12', '2027-03-15');
    $service = app(FlightsService::class);

    // When the first search caches its response.
    $first = $service->search($criteria);
    Http::assertSentCount(1);

    // Then, once the TTL has elapsed, the entry is gone.
    CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(3601));
    expect(Cache::get($criteria->cacheKey()))->toBeNull();

    // And the same search scrapes again and replaces the cached entry with
    // the fresh response.
    $second = $service->search($criteria);

    expect($second)->toBe($first);
    Http::assertSentCount(2);
    expect(Cache::get($criteria->cacheKey()))->toBe($second);
});
