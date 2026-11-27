<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\FlightSearchCriteria;
use App\Http\Requests\FlightsSearchRequest;
use App\Services\Flights\FlightsService;
use Illuminate\Http\JsonResponse;

/**
 * Thin HTTP shell for GET /api/flights.
 *
 * It validates the query string, builds the search criteria and maps the
 * service result to JSON. All scraping and cache coordination lives in
 * FlightsService.
 */
final class FlightsController extends Controller
{
    public function index(FlightsSearchRequest $request, FlightsService $service): JsonResponse
    {
        $validated = $request->validated();

        $criteria = new FlightSearchCriteria(
            origin: strtoupper((string) $validated['origin']),
            destination: strtoupper((string) $validated['destination']),
            departureDate: (string) $validated['departure_date'],
            returnDate: (string) $validated['return_date'],
        );

        $result = $service->search($criteria);

        return response()->json($result->toArray());
    }
}
