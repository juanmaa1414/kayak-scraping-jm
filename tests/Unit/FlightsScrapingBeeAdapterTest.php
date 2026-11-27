<?php

declare(strict_types=1);

use App\Exceptions\Scraping\ProviderHttpException;
use App\Exceptions\Scraping\ProviderNotConfiguredException;
use App\Exceptions\Scraping\ProviderTimeoutException;
use App\Services\Scraping\FlightsScrapingBeeAdapter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const SCRAPINGBEE_ENDPOINT = 'https://app.scrapingbee.test/api/v1';
const KAYAK_RESULTS_URL = 'https://www.kayak.com/flights/AGP-MAD/2027-03-12/2027-03-15?ucs=n8pldp&sort=bestflight_a';

function scrapingBeeAdapter(string $apiKey = 'test-api-key'): FlightsScrapingBeeAdapter
{
    return new FlightsScrapingBeeAdapter(
        apiKey: $apiKey,
        baseUrl: SCRAPINGBEE_ENDPOINT,
        timeoutSeconds: 10,
        renderJs: true,
        countryCode: 'es',
        retryBackoffMilliseconds: 0,
    );
}

it('returns the html body on a successful provider response', function (): void {
    // Having a provider that answers with a rendered results page.
    Http::fake([
        '*' => Http::response('<html>flight results</html>', 200),
    ]);
    Log::spy();

    // When the adapter fetches the page.
    $html = scrapingBeeAdapter()->fetchHtml(KAYAK_RESULTS_URL);

    // Then it returns the HTML and calls the provider exactly once with the
    // configured credentials and render options.
    expect($html)->toBe('<html>flight results</html>');
    Http::assertSentCount(1);
    Log::shouldNotHaveReceived('warning');
    Http::assertSent(function (Request $request): bool {
        $query = [];
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        $requestUrl = strtok($request->url(), '?');

        return $requestUrl === SCRAPINGBEE_ENDPOINT
            && $query['api_key'] === 'test-api-key'
            && $query['url'] === KAYAK_RESULTS_URL
            && $query['render_js'] === 'true'
            && $query['country_code'] === 'es';
    });
});

it('recovers a transient provider failure and logs the retry', function (): void {
    // Having a provider that fails once and then succeeds.
    Http::fakeSequence()
        ->push('upstream error', 500)
        ->push('<html>recovered results</html>', 200);

    Log::spy();

    // When the adapter fetches the page.
    $html = scrapingBeeAdapter()->fetchHtml(KAYAK_RESULTS_URL);

    // Then the successful HTML is returned after exactly two calls.
    expect($html)->toBe('<html>recovered results</html>');
    Http::assertSentCount(2);

    // And the retry attempt is visible in the logs together with its cause.
    Log::shouldHaveReceived('info')
        ->with(FlightsScrapingBeeAdapter::REQUEST_STARTED_EVENT, Mockery::on(
            fn (array $context): bool => $context['attempt'] === 1,
        ))
        ->once();

    Log::shouldHaveReceived('warning')
        ->with(FlightsScrapingBeeAdapter::REQUEST_RETRY_EVENT, Mockery::on(
            fn (array $context): bool => $context['attempt'] === 2
                && $context['previous_http_status'] === 500,
        ))
        ->once();
});

it('maps a non-success provider response after the allowed attempts', function (int $status, int $expectedAttempts): void {
    // Having a provider that always rejects the request with this status.
    Http::fake([
        '*' => Http::response('provider error', $status),
    ]);

    // When the adapter fetches the page.
    $exception = null;
    try {
        scrapingBeeAdapter()->fetchHtml(KAYAK_RESULTS_URL);
    } catch (ProviderHttpException $caught) {
        $exception = $caught;
    }

    // Then the typed error carries the status and the attempts actually made:
    // project-side 4xx fail fast, provider-attributable 5xx exhaust the budget.
    expect($exception)
        ->toBeInstanceOf(ProviderHttpException::class)
        ->and($exception->httpStatus)->toBe($status)
        ->and($exception->attempts)->toBe($expectedAttempts);

    Http::assertSentCount($expectedAttempts);
})->with([
    'non-retryable 4xx' => [401, 1],
    'retryable 5xx exhausted' => [503, 3],
]);

it('fails with a typed timeout error after all attempts', function (): void {
    // Having a provider that times out on every attempt.
    Http::fake(fn () => throw new ConnectionException(
        'cURL error 28: Operation timed out after 10000 milliseconds'
    ));

    // When the adapter fetches the page.
    $exception = null;
    try {
        scrapingBeeAdapter()->fetchHtml(KAYAK_RESULTS_URL);
    } catch (ProviderTimeoutException $caught) {
        $exception = $caught;
    }

    // Then it gives up with the timeout reason after three attempts.
    expect($exception)
        ->toBeInstanceOf(ProviderTimeoutException::class)
        ->and($exception->reason)->toBe('timeout')
        ->and($exception->attempts)->toBe(3);
});

it('fails immediately without a request when the api key is missing', function (): void {
    // Having no provider credentials configured.
    Http::fake();

    // When the adapter fetches the page.
    $exception = null;
    try {
        scrapingBeeAdapter(apiKey: '')->fetchHtml(KAYAK_RESULTS_URL);
    } catch (ProviderNotConfiguredException $caught) {
        $exception = $caught;
    }

    // Then it fails with the configuration error and no upstream call.
    expect($exception)
        ->toBeInstanceOf(ProviderNotConfiguredException::class)
        ->and($exception->attempts)->toBe(1);

    Http::assertNothingSent();
});
