<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Exceptions\Scraping\ProviderNotConfiguredException;
use App\Exceptions\Scraping\ScrapingException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Renders the uniform API response for every scraping failure and emits the
 * single structured WARN entry that a future provider-outage alert can watch.
 */
final class ScrapingFailureRenderer
{
    public const FAILURE_EVENT = 'SCRAPING_PROVIDER_FAILURE';

    public const FAILURE_CODE = 'scraping_provider_failure';

    public const CONFIGURATION_CODE = 'scraping_provider_configuration';

    public const CONFIGURATION_EVENT = 'SCRAPING_PROVIDER_CONFIGURATION';

    public function render(ScrapingException $exception, Request $request): JsonResponse
    {
        if ($exception instanceof ProviderNotConfiguredException) {
            $this->logConfigurationFailure($exception, $request);

            return $this->configurationErrorResponse();
        }

        $this->logFailure($exception, $request);

        return $this->providerFailureResponse();
    }

    private function configurationErrorResponse(): JsonResponse
    {
        $body = [
            'error' => [
                'code' => self::CONFIGURATION_CODE,
                'message' => 'The scraping provider is not configured.',
            ],
        ];

        return response()->json($body, 500);
    }

    private function providerFailureResponse(): JsonResponse
    {
        $body = [
            'error' => [
                'code' => self::FAILURE_CODE,
                'message' => 'The scraping provider could not complete the search.',
            ],
        ];

        return response()->json($body, 502);
    }

    private function logFailure(ScrapingException $exception, Request $request): void
    {
        $context = $this->failureContext(self::FAILURE_EVENT, $exception, $request);

        Log::warning($this->logMessage(self::FAILURE_EVENT, $exception), $context);
    }

    private function logConfigurationFailure(ScrapingException $exception, Request $request): void
    {
        $context = $this->failureContext(self::CONFIGURATION_EVENT, $exception, $request);

        Log::warning($this->logMessage(self::CONFIGURATION_EVENT, $exception), $context);
    }

    private function logMessage(string $event, ScrapingException $exception): string
    {
        return sprintf('%s: %s', $event, $exception->getMessage());
    }

    /**
     * @return array<string, mixed>
     */
    private function failureContext(string $event, ScrapingException $exception, Request $request): array
    {
        $context = [
            'event' => $event,
            'params' => $request->only([
                'origin',
                'destination',
                'departure_date',
                'return_date',
            ]),
            ...$exception->context(),
        ];

        return $context;
    }
}
