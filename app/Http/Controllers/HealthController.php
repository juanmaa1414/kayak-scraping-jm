<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Flights\FlightsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Minimal liveness and freshness probe. It never triggers a search.
 */
final class HealthController extends Controller
{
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
