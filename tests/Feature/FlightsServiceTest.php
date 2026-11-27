<?php

declare(strict_types=1);

use App\DTOs\FlightSearchCriteria;
use App\Exceptions\Scraping\ProviderHttpException;
use App\Services\Flights\FlightsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function validKayakResultsHtml(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/kayak/results-valid.html'));
}

beforeEach(function (): void {
    Cache::flush();
});

it('scrapes once and serves the second identical search from the cache', function (): void {
    // Having a provider that answers with a valid results page.
    Http::fake([
        '*' => Http::response(validKayakResultsHtml(), 200),
    ]);

    $criteria = new FlightSearchCriteria(
        origin: 'AGP',
        destination: 'MAD',
        departureDate: '2027-03-12',
        returnDate: '2027-03-15',
    );

    $service = app(FlightsService::class);

    // When the same search is performed twice.
    $first = $service->search($criteria);
    $second = $service->search($criteria);

    // Then both responses are identical and upstream was called only once.
    expect($first->toArray())->toBe($second->toArray());
    Http::assertSentCount(1);

    // And the search result and last successful scrape are cached.
    expect(Cache::has($criteria->cacheKey()))->toBeTrue()
        ->and(Cache::get($criteria->cacheKey()))->toBeArray()->toHaveCount(8)
        ->and(Cache::get(FlightsService::LAST_SCRAPE_KEY))->toBeInt();
});

it('caches different parameter sets separately', function (): void {
    // Having a provider that always returns a valid page.
    Http::fake([
        '*' => Http::response(validKayakResultsHtml(), 200),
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
