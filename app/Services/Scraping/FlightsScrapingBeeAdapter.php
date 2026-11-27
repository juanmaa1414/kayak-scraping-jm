<?php

declare(strict_types=1);

namespace App\Services\Scraping;

use App\Contracts\ScrapingProvider;
use App\Exceptions\Scraping\ProviderHttpException;
use App\Exceptions\Scraping\ProviderNotConfiguredException;
use App\Exceptions\Scraping\ProviderTimeoutException;
use App\Exceptions\Scraping\ProviderTransportException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Fetches rendered HTML through ScrapingBee's HTTP API.
 *
 * Provider-attributable failures (HTTP 5xx, HTTP 429, transport errors and
 * timeouts) are retried twice, for three attempts in total. Configuration
 * problems and other 4xx responses fail immediately because retrying cannot
 * fix them.
 */
final class FlightsScrapingBeeAdapter implements ScrapingProvider
{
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
    ) {
    }

    public function fetchHtml(string $url): string
    {
        $this->ensureConfigured();

        $startedAt = hrtime(true);
        $attempt = 1;

        while (true) {
            try {
                $response = $this->sendRequest($url);
            } catch (ConnectionException $exception) {
                if ($this->hasAttemptsLeft($attempt)) {
                    $this->waitBeforeRetry();
                    $attempt++;

                    continue;
                }

                throw $this->exceptionForConnectionFailure($exception, $attempt, $startedAt);
            }

            if ($response->successful()) {
                return $response->body();
            }

            if ($this->isProviderAttributableStatus($response->status()) && $this->hasAttemptsLeft($attempt)) {
                $this->waitBeforeRetry();
                $attempt++;

                continue;
            }

            throw $this->exceptionForHttpFailure($response->status(), $attempt, $startedAt);
        }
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

    private function sendRequest(string $url): Response
    {
        $endpoint = rtrim($this->baseUrl, '/');

        return Http::timeout($this->timeoutSeconds)
            ->accept('text/html')
            ->get($endpoint, $this->queryParameters($url));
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

    private function hasAttemptsLeft(int $attempt): bool
    {
        return $attempt < self::MAX_ATTEMPTS;
    }

    private function isProviderAttributableStatus(int $status): bool
    {
        return $status === 429 || $status >= 500;
    }

    private function waitBeforeRetry(): void
    {
        if ($this->retryBackoffMilliseconds <= 0) {
            return;
        }

        usleep($this->retryBackoffMilliseconds * 1000);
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
