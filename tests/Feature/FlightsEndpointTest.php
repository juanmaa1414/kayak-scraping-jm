<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Cache::flush();

    Http::fake([
        '*' => Http::response(kayakFixtureHtml('results-valid.html'), 200),
    ]);
});

it('returns the normalized flights array for a valid search', function (): void {
    // Having a valid search on the query string.
    $url = flightSearchUrl();

    // When the endpoint is called.
    $response = $this->getJson($url);

    // Then it answers 200 with the schema-shaped flights array.
    $response->assertOk()
        ->assertJsonStructure([
            'flights' => [
                '*' => [
                    'price',
                    'currency',
                    'origin' => ['code', 'city'],
                    'destination' => ['code', 'city'],
                    'departure',
                    'arrival',
                    'durationInMinutes',
                    'stopCount',
                    'flightNumber',
                    'marketingCarrier' => ['code', 'name'],
                    'operatingCarrier' => ['code', 'name'],
                ],
            ],
        ]);

    expect($response->json('flights'))->toBeArray()->toHaveCount(8);
});

it('rejects a request missing a required query parameter', function (string $parameter): void {
    // Having a search with one required parameter removed.
    $query = flightSearchQuery();
    unset($query[$parameter]);

    // When the endpoint is called.
    $response = $this->getJson('/api/flights?'.http_build_query($query));

    // Then it answers 422 naming that parameter and never scrapes.
    $response->assertStatus(422)
        ->assertJsonValidationErrors($parameter);

    Http::assertNothingSent();
})->with(['origin', 'destination', 'departure_date', 'return_date']);

it('rejects an invalid date format', function (): void {
    // Having a departure date in the wrong format.
    $url = flightSearchUrl(['departure_date' => '12-01-2026']);

    // When the endpoint is called.
    $response = $this->getJson($url);

    // Then it answers 422 naming the departure date.
    $response->assertStatus(422)
        ->assertJsonValidationErrors('departure_date');

    Http::assertNothingSent();
});

it('rejects a past date', function (): void {
    // Having a departure date before today.
    $url = flightSearchUrl([
        'departure_date' => CarbonImmutable::today()->subDay()->toDateString(),
    ]);

    // When the endpoint is called.
    $response = $this->getJson($url);

    // Then it answers 422 naming the departure date and never scrapes.
    $response->assertStatus(422)
        ->assertJsonValidationErrors('departure_date');

    Http::assertNothingSent();
});

it('rejects a return date before the departure date', function (): void {
    // Having a return date earlier than the departure date.
    $departure = CarbonImmutable::today()->addDays(30);
    $url = flightSearchUrl([
        'departure_date' => $departure->toDateString(),
        'return_date' => $departure->subDay()->toDateString(),
    ]);

    // When the endpoint is called.
    $response = $this->getJson($url);

    // Then it answers 422 naming the return date and never scrapes.
    $response->assertStatus(422)
        ->assertJsonValidationErrors('return_date');

    Http::assertNothingSent();
});

it('rejects an invalid airport code', function (): void {
    // Having a code that is not three alphabetic characters.
    $url = flightSearchUrl(['origin' => 'MALAGA']);

    // When the endpoint is called.
    $response = $this->getJson($url);

    // Then it answers 422 naming the origin.
    $response->assertStatus(422)
        ->assertJsonValidationErrors('origin');

    Http::assertNothingSent();
});

it('does not offer a path-parameter form', function (): void {
    // Having the path-parameter form some clients might try.
    $response = $this->getJson('/api/flights/AGP-MAD/2027-03-12/2027-03-15');

    // When it is requested.
    // Then the route does not exist and no scrape is attempted.
    $response->assertNotFound();

    Http::assertNothingSent();
});
