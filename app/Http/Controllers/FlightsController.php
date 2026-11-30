<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\FlightSearchCriteria;
use App\Http\Requests\FlightsSearchRequest;
use App\Services\Flights\FlightsService;
use Illuminate\Http\JsonResponse;
use OpenApi\Spec as OA;

/**
 * Thin HTTP shell for GET /api/flights.
 *
 * It validates the query string, builds the search criteria and maps the
 * service result to JSON. All scraping and cache coordination lives in
 * FlightsService.
 */
final class FlightsController extends Controller
{
    #[OA\Operation\Get(
        path: '/api/flights',
        operationId: 'searchFlights',
        summary: 'Search flights for a route and date pair',
        description: 'Returns normalized Kayak results for a round trip. Responses are cached for one hour; a cache miss scrapes through the configured proxy.',
        tags: ['Flights'],
        parameters: [
            new OA\Parameter\Query(
                name: 'origin',
                required: true,
                description: 'Origin IATA airport code.',
                schema: new OA\Schema(type: 'string', pattern: '^[A-Za-z]{3}$', example: 'AGP'),
            ),
            new OA\Parameter\Query(
                name: 'destination',
                required: true,
                description: 'Destination IATA airport code.',
                schema: new OA\Schema(type: 'string', pattern: '^[A-Za-z]{3}$', example: 'MAD'),
            ),
            new OA\Parameter\Query(
                name: 'departure_date',
                required: true,
                description: 'Departure date in YYYY-MM-DD format (today or later).',
                schema: new OA\Schema(type: 'string', format: 'date', example: '2027-03-12'),
            ),
            new OA\Parameter\Query(
                name: 'return_date',
                required: true,
                description: 'Return date in YYYY-MM-DD format (today or later, not before the departure date).',
                schema: new OA\Schema(type: 'string', format: 'date', example: '2027-03-15'),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Normalized outbound and return flight legs.',
                content: new OA\MediaType\Json(
                    type: 'object',
                    properties: [
                        new OA\Property(
                            property: 'flights',
                            schema: new OA\Schema(
                                type: 'array',
                                items: new OA\Schema(
                                    type: 'object',
                                    properties: [
                                        new OA\Property(
                                            property: 'price',
                                            schema: new OA\Schema(type: 'number', example: 76),
                                        ),
                                        new OA\Property(
                                            property: 'currency',
                                            schema: new OA\Schema(type: 'string', example: 'EUR'),
                                        ),
                                        new OA\Property(
                                            property: 'origin',
                                            schema: new OA\Schema(
                                                type: 'object',
                                                properties: [
                                                    new OA\Property(
                                                        property: 'code',
                                                        schema: new OA\Schema(type: 'string', example: 'AGP'),
                                                    ),
                                                    new OA\Property(
                                                        property: 'city',
                                                        schema: new OA\Schema(type: 'string', example: 'Malaga'),
                                                    ),
                                                ],
                                            ),
                                        ),
                                        new OA\Property(
                                            property: 'destination',
                                            schema: new OA\Schema(
                                                type: 'object',
                                                properties: [
                                                    new OA\Property(
                                                        property: 'code',
                                                        schema: new OA\Schema(type: 'string', example: 'MAD'),
                                                    ),
                                                    new OA\Property(
                                                        property: 'city',
                                                        schema: new OA\Schema(type: 'string', example: 'Madrid Barajas'),
                                                    ),
                                                ],
                                            ),
                                        ),
                                        new OA\Property(
                                            property: 'departure',
                                            schema: new OA\Schema(type: 'string', format: 'date-time', example: '2027-03-12T12:35:00'),
                                        ),
                                        new OA\Property(
                                            property: 'arrival',
                                            schema: new OA\Schema(type: 'string', format: 'date-time', example: '2027-03-12T13:45:00'),
                                        ),
                                        new OA\Property(
                                            property: 'durationInMinutes',
                                            schema: new OA\Schema(type: 'integer', example: 70),
                                        ),
                                        new OA\Property(
                                            property: 'stopCount',
                                            schema: new OA\Schema(type: 'integer', example: 0),
                                        ),
                                        new OA\Property(
                                            property: 'flightNumber',
                                            schema: new OA\Schema(type: 'string', nullable: true, example: null),
                                        ),
                                        new OA\Property(
                                            property: 'marketingCarrier',
                                            schema: new OA\Schema(
                                                type: 'object',
                                                properties: [
                                                    new OA\Property(
                                                        property: 'code',
                                                        schema: new OA\Schema(type: 'string', example: 'UX'),
                                                    ),
                                                    new OA\Property(
                                                        property: 'name',
                                                        schema: new OA\Schema(type: 'string', example: 'Air Europa'),
                                                    ),
                                                ],
                                            ),
                                        ),
                                        new OA\Property(
                                            property: 'operatingCarrier',
                                            schema: new OA\Schema(
                                                type: 'object',
                                                properties: [
                                                    new OA\Property(
                                                        property: 'code',
                                                        schema: new OA\Schema(type: 'string', example: 'UX'),
                                                    ),
                                                    new OA\Property(
                                                        property: 'name',
                                                        schema: new OA\Schema(type: 'string', example: 'Air Europa'),
                                                    ),
                                                ],
                                            ),
                                        ),
                                    ],
                                ),
                            ),
                        ),
                    ],
                ),
            ),
            new OA\Response(
                response: 422,
                description: 'One or more query parameters are missing or invalid.',
                content: new OA\MediaType\Json(
                    type: 'object',
                    properties: [
                        new OA\Property(
                            property: 'message',
                            schema: new OA\Schema(type: 'string', example: 'The origin field is required.'),
                        ),
                        new OA\Property(
                            property: 'errors',
                            schema: new OA\Schema(
                                type: 'object',
                                additionalProperties: new OA\Schema(
                                    type: 'array',
                                    items: new OA\Schema(type: 'string'),
                                ),
                            ),
                        ),
                    ],
                ),
            ),
            new OA\Response(
                response: 500,
                description: 'The scraping provider is not configured.',
                content: new OA\MediaType\Json(
                    type: 'object',
                    example: [
                        'error' => [
                            'code' => 'scraping_provider_configuration',
                            'message' => 'The scraping provider is not configured.',
                        ],
                    ],
                ),
            ),
            new OA\Response(
                response: 502,
                description: 'The scraping provider could not complete the search.',
                content: new OA\MediaType\Json(
                    type: 'object',
                    example: [
                        'error' => [
                            'code' => 'scraping_provider_failure',
                            'message' => 'The scraping provider could not complete the search.',
                        ],
                    ],
                ),
            ),
        ],
    )]
    public function index(FlightsSearchRequest $request, FlightsService $service): JsonResponse
    {
        $validated = $request->validated();

        $criteria = new FlightSearchCriteria(
            origin: strtoupper((string) $validated['origin']),
            destination: strtoupper((string) $validated['destination']),
            departureDate: (string) $validated['departure_date'],
            returnDate: (string) $validated['return_date'],
        );

        $payload = $service->search($criteria);

        return response()->json($payload);
    }
}
