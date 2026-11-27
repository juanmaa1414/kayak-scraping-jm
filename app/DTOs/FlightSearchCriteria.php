<?php

declare(strict_types=1);

namespace App\DTOs;

/**
 * The four parameters that identify one flight search.
 *
 * The cache key lives here because it is derived from, and only meaningful
 * for, a complete search criteria value.
 */
final readonly class FlightSearchCriteria
{
    public function __construct(
        public string $origin,
        public string $destination,
        public string $departureDate,
        public string $returnDate,
    ) {
    }

    public function cacheKey(): string
    {
        $origin = strtoupper($this->origin);
        $destination = strtoupper($this->destination);

        return sprintf(
            'flights:%s:%s:%s:%s',
            $origin,
            $destination,
            $this->departureDate,
            $this->returnDate,
        );
    }
}
