<?php

declare(strict_types=1);

namespace App\Services\Scraping;

use App\Contracts\ScrapingProvider;
use App\Exceptions\Scraping\ProviderHttpException;
use App\Exceptions\Scraping\ProviderNotConfiguredException;
use App\Exceptions\Scraping\ProviderTimeoutException;
use App\Exceptions\Scraping\ProviderTransportException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fetches rendered HTML through ScrapingBee's HTTP API.
 *
 * Provider-attributable failures (HTTP 5xx, HTTP 429, transport errors and
 * timeouts) are retried twice, for three attempts in total, using Laravel's
 * HTTP client retry policy. Configuration problems and other 4xx responses
 * fail immediately because retrying cannot fix them.
 */
final class FlightsScrapingBeeAdapter implements ScrapingProvider
{
    public const REQUEST_STARTED_EVENT = 'flights.provider_request_started';

    public const REQUEST_RETRY_EVENT = 'flights.provider_request_retry';

    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly int $timeoutSeconds,
        private readonly bool $renderJs,
        private readonly string $countryCode,
        private readonly int $waitMilliseconds = 0,
        private readonly string $providerName = 'scrapingbee',
        private readonly int $retryBackoffMilliseconds = 250,
    ) {}

    public function fetchHtml(string $url): string
    {
        $this->ensureConfigured();

        $startedAt = hrtime(true);
        $attempts = 0;
        $lastFailure = null;

        try {
            $response = Http::timeout($this->timeoutSeconds)
                ->accept('text/html')
                ->retry(
                    times: self::MAX_ATTEMPTS,
                    sleepMilliseconds: $this->retryBackoffMilliseconds,
                    when: function (?Throwable $exception) use (&$lastFailure): bool {
                        $lastFailure = $exception;

                        return $this->isRetryableFailure($exception);
                    },
                )
                ->beforeSending(function (Request $request) use (&$attempts, &$lastFailure, $url): void {
                    $attempts++;

                    $this->logRequestAttempt($attempts, $url, $lastFailure);
                })
                ->get($this->endpoint(), $this->queryParameters($url));
        } catch (ConnectionException $exception) {
            throw $this->exceptionForConnectionFailure($exception, max(1, $attempts), $startedAt);
        } catch (RequestException $exception) {
            throw $this->exceptionForHttpFailure(
                $exception->response->status(),
                max(1, $attempts),
                $startedAt,
            );
        }

        if (! $response->successful()) {
            throw $this->exceptionForHttpFailure($response->status(), max(1, $attempts), $startedAt);
        }

        return $response->body();
    }

    private function ensureConfigured(): void
    {
        if (trim($this->apiKey) !== '') {
            return;
        }

        throw new ProviderNotConfiguredException(
            message: 'The scraping provider API key is not configured.',
            reason: 'not_configured',
            provider: $this->providerName,
        );
    }

    private function endpoint(): string
    {
        return rtrim($this->baseUrl, '/');
    }

    /**
     * @return array<string, string>
     */
    private function queryParameters(string $url): array
    {
        $parameters = [
            'api_key' => $this->apiKey,
            'url' => $url,
            'render_js' => $this->renderJs ? 'true' : 'false',
            'timeout' => (string) ($this->timeoutSeconds * 1000),
        ];

        if ($this->countryCode !== '') {
            $parameters['country_code'] = $this->countryCode;
        }

        if ($this->waitMilliseconds > 0) {
            $parameters['wait'] = (string) $this->waitMilliseconds;
        }

        return $parameters;
    }

    private function isRetryableFailure(?Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        if (! $exception instanceof RequestException) {
            return false;
        }

        return $this->isProviderAttributableStatus($exception->response->status());
    }

    private function isProviderAttributableStatus(int $status): bool
    {
        return $status === 429 || $status >= 500;
    }

    private function logRequestAttempt(int $attempt, string $url, ?Throwable $lastFailure): void
    {
        $context = [
            'attempt' => $attempt,
            'max_attempts' => self::MAX_ATTEMPTS,
            'url' => $url,
        ];

        if ($attempt === 1) {
            Log::info(self::REQUEST_STARTED_EVENT, $context);

            return;
        }

        Log::warning(self::REQUEST_RETRY_EVENT, [
            ...$context,
            'previous_error' => $lastFailure?->getMessage(),
            'previous_http_status' => $this->httpStatusOf($lastFailure),
        ]);
    }

    private function httpStatusOf(?Throwable $exception): ?int
    {
        if (! $exception instanceof RequestException) {
            return null;
        }

        return $exception->response->status();
    }

    private function exceptionForConnectionFailure(
        ConnectionException $exception,
        int $attempts,
        int $startedAt,
    ): ProviderTransportException {
        $latencyMs = $this->elapsedMilliseconds($startedAt);

        if ($this->looksLikeTimeout($exception)) {
            return new ProviderTimeoutException(
                message: 'The scraping provider did not answer within the configured timeout.',
                reason: 'timeout',
                provider: $this->providerName,
                attempts: $attempts,
                latencyMs: $latencyMs,
                previous: $exception,
            );
        }

        return new ProviderTransportException(
            message: 'The scraping provider could not be reached.',
            reason: 'transport_error',
            provider: $this->providerName,
            attempts: $attempts,
            latencyMs: $latencyMs,
            previous: $exception,
        );
    }

    private function looksLikeTimeout(ConnectionException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'timed out') || str_contains($message, 'timeout');
    }

    private function exceptionForHttpFailure(
        int $status,
        int $attempts,
        int $startedAt,
    ): ProviderHttpException {
        return new ProviderHttpException(
            message: sprintf('The scraping provider returned HTTP %d.', $status),
            reason: $status === 429 ? 'rate_limited' : 'http_error',
            provider: $this->providerName,
            httpStatus: $status,
            attempts: $attempts,
            latencyMs: $this->elapsedMilliseconds($startedAt),
        );
    }

    private function elapsedMilliseconds(int $startedAt): float
    {
        return (hrtime(true) - $startedAt) / 1_000_000;
    }
}
