<?php

declare(strict_types=1);

namespace App\DTOs;

/**
 * The normalized result of one flight search: outbound and return legs in a
 * single list, exactly as the API response expects them.
 */
final readonly class FlightsResult
{
    /**
     * @param list<Flight> $flights
     */
    public function __construct(
        public array $flights,
    ) {
    }

    /**
     * @param list<array{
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
     * }> $flights
     */
    public static function fromArray(array $flights): self
    {
        $flightObjects = array_map(
            static fn (array $flight): Flight => Flight::fromArray($flight),
            $flights,
        );

        return new self($flightObjects);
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
    public function toArray(): array
    {
        $flights = array_map(
            static fn (Flight $flight): array => $flight->toArray(),
            $this->flights,
        );

        $result = ['flights' => $flights];

        return $result;
    }
}
