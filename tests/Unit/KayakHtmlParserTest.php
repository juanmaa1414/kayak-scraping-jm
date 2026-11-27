<?php

declare(strict_types=1);

use App\Exceptions\Scraping\UnparseableFlightContentException;
use App\Services\Parsing\KayakHtmlParser;

function kayakFixture(string $filename): string
{
    return (string) file_get_contents(__DIR__.'/../Fixtures/kayak/'.$filename);
}

function kayakParser(): KayakHtmlParser
{
    return new KayakHtmlParser(providerName: 'scrapingbee');
}

it('parses a valid results page into normalized flight legs', function (): void {
    // Having a results page captured from the provider (trimmed to its first cards).
    $html = kayakFixture('results-valid.html');

    // When the parser normalizes it.
    $result = kayakParser()->parse($html);
    $payload = $result->toArray();

    // Then every rendered result card produced its outbound and return legs.
    expect($payload)->toHaveKey('flights')
        ->and($payload['flights'])->toHaveCount(8);

    $outbound = $payload['flights'][0];
    $return = $payload['flights'][1];

    // And the outbound leg carries the page's route, times and carrier.
    expect($outbound['origin'])->toBe(['code' => 'AGP', 'city' => 'Malaga'])
        ->and($outbound['destination'])->toBe(['code' => 'MAD', 'city' => 'Madrid Barajas'])
        ->and($outbound['departure'])->toBe('2027-03-12T12:35:00')
        ->and($outbound['arrival'])->toBe('2027-03-12T13:45:00')
        ->and($outbound['durationInMinutes'])->toBe(70)
        ->and($outbound['stopCount'])->toBe(0)
        ->and($outbound['flightNumber'])->toBeNull()
        ->and($outbound['marketingCarrier'])->toBe(['code' => 'UX', 'name' => 'Air Europa'])
        ->and($outbound['operatingCarrier'])->toBe(['code' => 'UX', 'name' => 'Air Europa']);

    // And the return leg uses the return date and the inverse route.
    expect($return['origin'])->toBe(['code' => 'MAD', 'city' => 'Madrid Barajas'])
        ->and($return['destination'])->toBe(['code' => 'AGP', 'city' => 'Malaga'])
        ->and($return['departure'])->toBe('2027-03-15T16:40:00')
        ->and($return['arrival'])->toBe('2027-03-15T18:00:00');
});

it('advances the arrival date for a red-eye leg marked with plus one', function (): void {
    // Having the same results page, which includes a leg landing after midnight.
    $payload = kayakParser()->parse(kayakFixture('results-valid.html'))->toArray();

    // When looking for the overnight leg.
    $overnight = collect($payload['flights'])->first(
        fn (array $flight): bool => $flight['departure'] === '2027-03-12T22:50:00'
    );

    // Then its arrival rolls over to the next day.
    expect($overnight)->not->toBeNull()
        ->and($overnight['arrival'])->toBe('2027-03-13T00:05:00')
        ->and($overnight['durationInMinutes'])->toBe(75);
});

it('keeps the schema types for every parsed flight', function (): void {
    // Having a parsed results page.
    $payload = kayakParser()->parse(kayakFixture('results-valid.html'))->toArray();

    // When inspecting every flight.
    // Then all required fields keep their declared types.
    foreach ($payload['flights'] as $flight) {
        expect($flight['price'])->toBeNumeric()
            ->and($flight['currency'])->toBeString()
            ->and($flight['departure'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/')
            ->and($flight['arrival'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/')
            ->and($flight['durationInMinutes'])->toBeInt()
            ->and($flight['stopCount'])->toBeInt()
            ->and($flight['flightNumber'])->toBeNull();
    }
});

it('rejects a blocked or captcha page', function (): void {
    // Having a page that the provider returned blocked.
    $html = kayakFixture('results-blocked.html');

    // When the parser tries to normalize it.
    // Then it refuses to return any partial result.
    expect(fn () => kayakParser()->parse($html))
        ->toThrow(UnparseableFlightContentException::class);
});

it('rejects a result card missing a required field', function (): void {
    // Having a page where the first card lost its price.
    $html = kayakFixture('results-incomplete.html');

    // When the parser tries to normalize it.
    // Then it fails instead of returning that card with a partial flight.
    expect(fn () => kayakParser()->parse($html))
        ->toThrow(UnparseableFlightContentException::class);
});

it('rejects an empty page', function (): void {
    // Having no usable HTML at all.
    $html = '';

    // When the parser tries to normalize it.
    // Then it fails with the content exception.
    expect(fn () => kayakParser()->parse($html))
        ->toThrow(UnparseableFlightContentException::class);
});
