<?php

declare(strict_types=1);

use App\Support\Kayak\KayakResultsUrlBuilder;

it('builds the kayak results url from the four search parameters', function (): void {
    // Having a search for a round trip between two airports on fixed dates.
    $builder = new KayakResultsUrlBuilder();

    // When the results URL is built.
    $url = $builder->build('AGP', 'MAD', '2027-03-12', '2027-03-15');

    // Then it points at Kayak's results page with the required query flags.
    expect($url)->toBe(
        'https://www.kayak.com/flights/AGP-MAD/2027-03-12/2027-03-15?ucs=n8pldp&sort=bestflight_a'
    );
});

it('normalizes lowercase airport codes', function (): void {
    // Having lowercase codes as a client might submit them.
    $builder = new KayakResultsUrlBuilder();

    // When the results URL is built.
    $url = $builder->build('agp', 'mad', '2027-03-12', '2027-03-15');

    // Then the route uses the uppercase IATA form.
    expect($url)->toContain('/flights/AGP-MAD/');
});
