<?php

declare(strict_types=1);

namespace App\OpenApi;

use OpenApi\Spec as OA;

/**
 * OpenAPI metadata discovered by l5-swagger. The endpoints themselves are
 * annotated on their controllers.
 */
#[OA\Info(
    version: '1.0.0',
    title: 'Kayak Flights API',
    description: 'Serves normalized Kayak flight results through a scraping proxy with a one-hour Redis cache.',
)]
#[OA\Server(url: '/', description: 'Current application host')]
#[OA\Tag(name: 'Flights', description: 'Flight search and cache behavior')]
#[OA\Tag(name: 'Health', description: 'Liveness and scrape freshness')]
final class ApiDocumentation {}
