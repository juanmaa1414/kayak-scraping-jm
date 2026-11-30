<?php

declare(strict_types=1);

use App\Exceptions\Scraping\UnparseableFlightContentException;
use App\Services\Parsing\KayakHtmlParser;

function kayakParser(): KayakHtmlParser
{
    return new KayakHtmlParser(providerName: 'scrapingbee');
}

it('parses a valid results page into normalized flight legs', function (): void {
    // Having a results page captured from the provider (trimmed to its first cards).
    $html = kayakFixtureHtml('results-valid.html');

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
    $payload = kayakParser()->parse(kayakFixtureHtml('results-valid.html'))->toArray();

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
    $payload = kayakParser()->parse(kayakFixtureHtml('results-valid.html'))->toArray();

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

it('skips non-flight and unparseable cards while keeping valid flights', function (): void {
    // Having a results page plus one train card and one malformed flight card.
    $extraCards = <<<'HTML'
        <div aria-label="Result item 99">
            <li class="hJSA-item">
                <input aria-label="Leg 1: Train, AGP 6:23am - MAD 9:09am. Select to show all results with this leg.">
            </li>
        </div>
        <div aria-label="Result item 100">
            <li class="hJSA-item">
                <input aria-label="Leg 1: Air Europa, AGP 7:00am - MAD 8:10am. Select to show all results with this leg.">
            </li>
        </div>
        HTML;

    $html = str_replace('</body>', $extraCards.'</body>', kayakFixtureHtml('results-valid.html'));

    // When the parser normalizes it.
    $payload = kayakParser()->parse($html)->toArray();

    // Then the valid cards are still returned and the extra cards are skipped.
    expect($payload['flights'])->toHaveCount(8);
});

it('decodes accented city names as UTF-8', function (): void {
    // Having a results page whose origin city carries a Spanish accent.
    $html = str_replace('title="Malaga"', 'title="Málaga"', kayakFixtureHtml('results-valid.html'));

    // When the parser normalizes it.
    $payload = kayakParser()->parse($html)->toArray();

    // Then the accent survives the DOM parsing unchanged.
    expect($payload['flights'][0]['origin']['city'])->toBe('Málaga');
});

it('rejects a blocked or captcha page', function (): void {
    // Having a page that the provider returned blocked.
    $html = kayakFixtureHtml('results-blocked.html');

    // When the parser tries to normalize it.
    // Then it refuses to return any partial result.
    expect(fn () => kayakParser()->parse($html))
        ->toThrow(UnparseableFlightContentException::class);
});

it('rejects a result card missing a required field', function (): void {
    // Having a page where the first card lost its price.
    $html = kayakFixtureHtml('results-incomplete.html');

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
