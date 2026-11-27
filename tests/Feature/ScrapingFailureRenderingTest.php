<?php

declare(strict_types=1);

use App\DTOs\FlightSearchCriteria;
use App\Exceptions\ScrapingFailureRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    Cache::flush();
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('renders a 502 and logs exactly one structured provider-failure warn', function (): void {
    // Having a provider that fails on every attempt.
    Http::fake([
        '*' => Http::response('upstream down', 503),
    ]);

    Log::spy();

    // When a cache-miss search reaches the failed provider.
    $response = $this->getJson(flightSearchUrl());

    // Then the API answers with the uniform 502 error body.
    $response->assertStatus(502)
        ->assertExactJson([
            'error' => [
                'code' => ScrapingFailureRenderer::FAILURE_CODE,
                'message' => 'The scraping provider could not complete the search.',
            ],
        ]);

    // And exactly one WARN entry carries the structured alert context.
    Log::shouldHaveReceived('warning')
        ->withArgs(function (string $message, array $context): bool {
            return $message === ScrapingFailureRenderer::FAILURE_EVENT.': The scraping provider returned HTTP 503.'
                && $context['event'] === ScrapingFailureRenderer::FAILURE_EVENT
                && $context['provider'] === 'scrapingbee'
                && $context['reason'] === 'http_error'
                && $context['message'] === 'The scraping provider returned HTTP 503.'
                && $context['http_status'] === 503
                && $context['attempts'] === 3
                && $context['params']['origin'] === 'AGP'
                && $context['params']['destination'] === 'MAD'
                && array_key_exists('latency_ms', $context);
        })
        ->once();
});

it('renders a 502 and warns when the returned html is unparseable', function (): void {
    // Having a provider that returns a blocked page instead of results.
    Http::fake([
        '*' => Http::response(kayakFixtureHtml('results-blocked.html'), 200),
    ]);

    Log::spy();

    // When a search reaches that page.
    $response = $this->getJson(flightSearchUrl());

    // Then the API answers 502 and the WARN identifies the content reason.
    $response->assertStatus(502)
        ->assertJsonPath('error.code', ScrapingFailureRenderer::FAILURE_CODE);

    Log::shouldHaveReceived('warning')
        ->withArgs(function (string $message, array $context): bool {
            return $message === ScrapingFailureRenderer::FAILURE_EVENT.': The provider returned a blocked or captcha page.'
                && $context['reason'] === 'unparseable_content'
                && $context['message'] === 'The provider returned a blocked or captcha page.'
                && $context['http_status'] === null
                && $context['attempts'] === 1;
        })
        ->once();
});

it('renders a 500 configuration error when the provider key is missing', function (): void {
    // Having no provider credentials configured.
    config(['services.scrapingbee.api_key' => '']);

    Http::fake();
    Log::spy();

    // When a search arrives.
    $response = $this->getJson(flightSearchUrl());

    // Then it answers 500 with the configuration code and never calls the
    // provider.
    $response->assertStatus(500)
        ->assertExactJson([
            'error' => [
                'code' => ScrapingFailureRenderer::CONFIGURATION_CODE,
                'message' => 'The scraping provider is not configured.',
            ],
        ]);

    Http::assertNothingSent();

    // And the configuration failure leaves its own WARN entry, distinguishable
    // from provider-side failures.
    Log::shouldHaveReceived('warning')
        ->withArgs(function (string $message, array $context): bool {
            return $message === ScrapingFailureRenderer::CONFIGURATION_EVENT.': The scraping provider API key is not configured.'
                && $context['event'] === ScrapingFailureRenderer::CONFIGURATION_EVENT
                && $context['reason'] === 'not_configured'
                && $context['message'] === 'The scraping provider API key is not configured.';
        })
        ->once();
});

it('answers 502 instead of the expired response when the re-scrape fails', function (): void {
    // Having a provider that answers the first scrape and then fails every
    // attempt.
    $scrapes = 0;
    Http::fake(function () use (&$scrapes) {
        $scrapes++;

        return $scrapes === 1
            ? Http::response(kayakFixtureHtml('results-valid.html'), 200)
            : Http::response('upstream down', 503);
    });

    $query = flightSearchQuery();
    $url = '/api/flights?'.http_build_query($query);
    $criteria = new FlightSearchCriteria(
        origin: strtoupper($query['origin']),
        destination: strtoupper($query['destination']),
        departureDate: $query['departure_date'],
        returnDate: $query['return_date'],
    );

    // When the first search caches its response and the entry then expires.
    $this->getJson($url)->assertOk();
    expect(Cache::get($criteria->cacheKey()))->toBeArray();

    CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(3601));
    expect(Cache::get($criteria->cacheKey()))->toBeNull();

    Log::spy();

    // Then the expired search fails its fresh scrape on every attempt.
    $response = $this->getJson($url);

    // And the API answers the uniform 502 error body, never the stale flights.
    $response->assertStatus(502)
        ->assertExactJson([
            'error' => [
                'code' => ScrapingFailureRenderer::FAILURE_CODE,
                'message' => 'The scraping provider could not complete the search.',
            ],
        ]);

    expect($response->json('flights'))->toBeNull()
        ->and($scrapes)->toBe(4); // The priming scrape plus three failed attempts.

    // And the failure leaves its single final WARN entry.
    Log::shouldHaveReceived('warning')
        ->withArgs(function (string $message, array $context) use ($criteria): bool {
            return $message === ScrapingFailureRenderer::FAILURE_EVENT.': The scraping provider returned HTTP 503.'
                && $context['event'] === ScrapingFailureRenderer::FAILURE_EVENT
                && $context['params']['origin'] === $criteria->origin
                && $context['attempts'] === 3;
        })
        ->once();
});
