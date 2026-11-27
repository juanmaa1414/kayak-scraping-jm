<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Flights\FlightsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use OpenApi\Spec as OA;

/**
 * Minimal liveness and freshness probe. It never triggers a search.
 */
final class HealthController extends Controller
{
    #[OA\Operation\Get(
        path: '/health',
        operationId: 'health',
        summary: 'Service health and scrape freshness',
        description: 'Reports liveness, the current server time, and the age of the last successful scrape. It never triggers a search.',
        tags: ['Health'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Service is healthy.',
                content: new OA\MediaType\Json(
                    type: 'object',
                    properties: [
                        new OA\Property(
                            property: 'status',
                            schema: new OA\Schema(type: 'string', example: 'ok'),
                        ),
                        new OA\Property(
                            property: 'timestamp',
                            schema: new OA\Schema(type: 'string', format: 'date-time', example: '2027-03-12T10:00:00+00:00'),
                        ),
                        new OA\Property(
                            property: 'lastScrapeAgeSeconds',
                            schema: new OA\Schema(type: 'integer', nullable: true, example: 42),
                        ),
                    ],
                ),
            ),
        ],
    )]
    public function show(): JsonResponse
    {
        $lastScrapeAt = Cache::get(FlightsService::LAST_SCRAPE_KEY);

        $body = [
            'status' => 'ok',
            'timestamp' => CarbonImmutable::now()->toIso8601String(),
            'lastScrapeAgeSeconds' => $this->lastScrapeAgeSeconds($lastScrapeAt),
        ];

        return response()->json($body);
    }

    private function lastScrapeAgeSeconds(mixed $lastScrapeAt): ?int
    {
        if (! is_numeric($lastScrapeAt)) {
            return null;
        }

        $age = CarbonImmutable::now()->getTimestamp() - (int) $lastScrapeAt;

        return max(0, $age);
    }
}
