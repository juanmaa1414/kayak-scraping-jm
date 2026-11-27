<?php

declare(strict_types=1);

namespace App\DTOs;

use Carbon\CarbonImmutable;

/**
 * One normalized flight leg.
 *
 * Departure and arrival are local wall-clock times at their respective
 * airports, formatted as ISO 8601 without an offset. `flightNumber` is the
 * only field the upstream page may legitimately leave unknown.
 */
final readonly class Flight
{
    private const DATETIME_FORMAT = 'Y-m-d\TH:i:s';

    public function __construct(
        public int|float $price,
        public string $currency,
        public Airport $origin,
        public Airport $destination,
        public CarbonImmutable $departure,
        public CarbonImmutable $arrival,
        public int $durationInMinutes,
        public int $stopCount,
        public ?string $flightNumber,
        public Carrier $marketingCarrier,
        public Carrier $operatingCarrier,
    ) {
    }

    /**
     * @param array{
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
     * } $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            price: $data['price'],
            currency: $data['currency'],
            origin: Airport::fromArray($data['origin']),
            destination: Airport::fromArray($data['destination']),
            departure: CarbonImmutable::parse($data['departure'], 'UTC'),
            arrival: CarbonImmutable::parse($data['arrival'], 'UTC'),
            durationInMinutes: $data['durationInMinutes'],
            stopCount: $data['stopCount'],
            flightNumber: $data['flightNumber'],
            marketingCarrier: Carrier::fromArray($data['marketingCarrier']),
            operatingCarrier: Carrier::fromArray($data['operatingCarrier']),
        );
    }

    /**
     * @return array{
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
     * }
     */
    public function toArray(): array
    {
        $origin = $this->origin->toArray();
        $destination = $this->destination->toArray();
        $marketingCarrier = $this->marketingCarrier->toArray();
        $operatingCarrier = $this->operatingCarrier->toArray();
        $departure = $this->departure->format(self::DATETIME_FORMAT);
        $arrival = $this->arrival->format(self::DATETIME_FORMAT);

        $flight = [
            'price' => $this->price,
            'currency' => $this->currency,
            'origin' => $origin,
            'destination' => $destination,
            'departure' => $departure,
            'arrival' => $arrival,
            'durationInMinutes' => $this->durationInMinutes,
            'stopCount' => $this->stopCount,
            'flightNumber' => $this->flightNumber,
            'marketingCarrier' => $marketingCarrier,
            'operatingCarrier' => $operatingCarrier,
        ];

        return $flight;
    }
}
