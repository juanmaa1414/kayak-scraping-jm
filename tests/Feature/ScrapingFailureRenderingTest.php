<?php

declare(strict_types=1);

use App\Exceptions\ScrapingFailureRenderer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    Cache::flush();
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
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            return $message === ScrapingFailureRenderer::FAILURE_EVENT
                && $context['event'] === ScrapingFailureRenderer::FAILURE_EVENT
                && $context['provider'] === 'scrapingbee'
                && $context['reason'] === 'http_error'
                && $context['http_status'] === 503
                && $context['attempts'] === 3
                && $context['params']['origin'] === 'AGP'
                && $context['params']['destination'] === 'MAD'
                && array_key_exists('latency_ms', $context);
        });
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
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            return $message === ScrapingFailureRenderer::FAILURE_EVENT
                && $context['reason'] === 'unparseable_content'
                && $context['http_status'] === null
                && $context['attempts'] === 1;
        });
});

it('renders a 500 configuration error when the provider key is missing', function (): void {
    // Having no provider credentials configured.
    config(['services.scrapingbee.api_key' => '']);

    Http::fake();
    Log::spy();

    // When a search arrives.
    $response = $this->getJson(flightSearchUrl());

    // Then it answers 500 with the configuration code, without calling the
    // provider or emitting a provider-failure WARN.
    $response->assertStatus(500)
        ->assertExactJson([
            'error' => [
                'code' => ScrapingFailureRenderer::CONFIGURATION_CODE,
                'message' => 'The scraping provider is not configured.',
            ],
        ]);

    Http::assertNothingSent();
    Log::shouldNotHaveReceived('warning');
});
