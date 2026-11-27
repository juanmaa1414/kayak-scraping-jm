<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit');

function kayakFixtureHtml(string $filename): string
{
    return (string) file_get_contents(__DIR__.'/Fixtures/kayak/'.$filename);
}

/**
 * @return array{origin: string, destination: string, departure_date: string, return_date: string}
 */
function flightSearchQuery(array $overrides = []): array
{
    $departure = CarbonImmutable::today()->addDays(30);
    $return = $departure->addDays(3);

    return array_merge([
        'origin' => 'AGP',
        'destination' => 'MAD',
        'departure_date' => $departure->toDateString(),
        'return_date' => $return->toDateString(),
    ], $overrides);
}

function flightSearchUrl(array $overrides = []): string
{
    return '/api/flights?'.http_build_query(flightSearchQuery($overrides));
}
