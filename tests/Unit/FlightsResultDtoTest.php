<?php

declare(strict_types=1);

use App\DTOs\Airport;
use App\DTOs\Carrier;
use App\DTOs\Flight;
use App\DTOs\FlightsResult;
use Carbon\CarbonImmutable;

function sampleFlight(): Flight
{
    return new Flight(
        price: 71,
        currency: 'USD',
        origin: new Airport(code: 'AGP', city: 'Málaga'),
        destination: new Airport(code: 'MAD', city: 'Madrid'),
        departure: CarbonImmutable::parse('2027-03-12 05:00:00'),
        arrival: CarbonImmutable::parse('2027-03-12 06:15:00'),
        durationInMinutes: 75,
        stopCount: 0,
        flightNumber: null,
        marketingCarrier: new Carrier(code: 'AE', name: 'Air Europa'),
        operatingCarrier: new Carrier(code: 'AE', name: 'Air Europa'),
    );
}

it('serializes a flight result to the brief schema', function (): void {
    // Having a result with one normalized flight leg.
    $result = new FlightsResult([sampleFlight()]);

    // When the result is converted to its array representation.
    $payload = $result->toArray();

    // Then the top-level structure is exactly the flights array.
    expect(array_keys($payload))->toBe(['flights'])
        ->and($payload['flights'])->toHaveCount(1);

    $flight = $payload['flights'][0];

    // And every flight field has the required key and type.
    expect(array_keys($flight))->toBe([
        'price',
        'currency',
        'origin',
        'destination',
        'departure',
        'arrival',
        'durationInMinutes',
        'stopCount',
        'flightNumber',
        'marketingCarrier',
        'operatingCarrier',
    ]);

    expect($flight['price'])->toBeInt()
        ->and($flight['currency'])->toBe('USD')
        ->and($flight['departure'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/')
        ->and($flight['arrival'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/')
        ->and($flight['durationInMinutes'])->toBeInt()
        ->and($flight['stopCount'])->toBeInt()
        ->and($flight['flightNumber'])->toBeNull();
});

it('serializes nested airports and carriers with code and name fields', function (): void {
    // Having a result with one normalized flight leg.
    $flight = (new FlightsResult([sampleFlight()]))->toArray()['flights'][0];

    // When inspecting the nested value objects.
    // Then airports expose code and city, and carriers expose code and name.
    expect($flight['origin'])->toBe(['code' => 'AGP', 'city' => 'Málaga'])
        ->and($flight['destination'])->toBe(['code' => 'MAD', 'city' => 'Madrid'])
        ->and($flight['marketingCarrier'])->toBe(['code' => 'AE', 'name' => 'Air Europa'])
        ->and($flight['operatingCarrier'])->toBe(['code' => 'AE', 'name' => 'Air Europa']);
});

it('keeps a known flight number and a decimal price', function (): void {
    // Having a flight that exposes its number and a decimal price.
    $flight = new Flight(
        price: 89.5,
        currency: 'EUR',
        origin: new Airport(code: 'MAD', city: 'Madrid'),
        destination: new Airport(code: 'AGP', city: 'Málaga'),
        departure: CarbonImmutable::parse('2027-03-15 18:30:00'),
        arrival: CarbonImmutable::parse('2027-03-15 19:40:00'),
        durationInMinutes: 70,
        stopCount: 1,
        flightNumber: 'IB 3864',
        marketingCarrier: new Carrier(code: 'IB', name: 'Iberia'),
        operatingCarrier: new Carrier(code: 'IB', name: 'Iberia'),
    );

    // When the flight is serialized.
    $payload = (new FlightsResult([$flight]))->toArray();

    // Then the numeric price and flight number are preserved.
    expect($payload['flights'][0]['price'])->toBe(89.5)
        ->and($payload['flights'][0]['flightNumber'])->toBe('IB 3864');
});

it('serializes an empty result as an empty flights list', function (): void {
    // Having no flights.
    $result = new FlightsResult([]);

    // When the result is serialized.
    $payload = $result->toArray();

    // Then the response still carries the flights key.
    expect($payload)->toBe(['flights' => []]);
});
