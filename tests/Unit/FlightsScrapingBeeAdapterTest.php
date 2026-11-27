<?php

declare(strict_types=1);

use App\Exceptions\Scraping\ProviderHttpException;
use App\Exceptions\Scraping\ProviderNotConfiguredException;
use App\Exceptions\Scraping\ProviderTimeoutException;
use App\Services\Scraping\FlightsScrapingBeeAdapter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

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

    // When the adapter fetches the page.
    $html = scrapingBeeAdapter()->fetchHtml(KAYAK_RESULTS_URL);

    // Then it returns the HTML and calls the provider exactly once with the
    // configured credentials and render options.
    expect($html)->toBe('<html>flight results</html>');
    Http::assertSentCount(1);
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

it('recovers a transient provider 500 on the second attempt', function (): void {
    // Having a provider that fails once and then succeeds.
    Http::fakeSequence()
        ->push('upstream error', 500)
        ->push('<html>recovered results</html>', 200);

    // When the adapter fetches the page.
    $html = scrapingBeeAdapter()->fetchHtml(KAYAK_RESULTS_URL);

    // Then the successful HTML is returned after exactly two calls.
    expect($html)->toBe('<html>recovered results</html>');
    Http::assertSentCount(2);
});

it('retries a rate limited provider and succeeds', function (): void {
    // Having a provider that rate limits twice before answering.
    Http::fakeSequence()
        ->push('', 429)
        ->push('', 429)
        ->push('<html>results after backoff</html>', 200);

    // When the adapter fetches the page.
    $html = scrapingBeeAdapter()->fetchHtml(KAYAK_RESULTS_URL);

    // Then the third attempt is used and its HTML returned.
    expect($html)->toBe('<html>results after backoff</html>');
    Http::assertSentCount(3);
});

it('fails with a typed http error after three provider 5xx responses', function (): void {
    // Having a provider that is down for every attempt.
    Http::fake([
        '*' => Http::response('upstream down', 503),
    ]);

    // When the adapter fetches the page.
    // Then it gives up with a typed HTTP error after three attempts.
    expect(fn () => scrapingBeeAdapter()->fetchHtml(KAYAK_RESULTS_URL))
        ->toThrow(ProviderHttpException::class);

    Http::assertSentCount(3);
});

it('fails with a typed timeout error when the provider never answers', function (): void {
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

    // Then it gives up with a typed timeout error after three attempts.
    expect($exception)
        ->toBeInstanceOf(ProviderTimeoutException::class)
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

    // Then it fails with the configuration error on a single attempt and no
    // upstream call is made.
    expect($exception)
        ->toBeInstanceOf(ProviderNotConfiguredException::class)
        ->and($exception->attempts)->toBe(1);

    Http::assertNothingSent();
});

it('does not retry a non-retryable provider 4xx response', function (): void {
    // Having a provider that rejects the request with a client error.
    Http::fake([
        '*' => Http::response('unauthorized', 401),
    ]);

    // When the adapter fetches the page.
    // Then it fails fast after one attempt.
    expect(fn () => scrapingBeeAdapter()->fetchHtml(KAYAK_RESULTS_URL))
        ->toThrow(ProviderHttpException::class);

    Http::assertSentCount(1);
});
