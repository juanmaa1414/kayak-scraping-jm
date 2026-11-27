<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Cache::flush();
});

it('reports ok with a null last scrape age before any scrape', function (): void {
    // Having a fresh instance with no successful scrape.
    // When the health endpoint is called.
    $response = $this->getJson('/health');

    // Then it answers 200 with the liveness payload and a null age.
    $response->assertOk()
        ->assertJsonPath('status', 'ok');

    expect($response->json('lastScrapeAgeSeconds'))->toBeNull()
        ->and($response->json('timestamp'))
        ->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/');
});

it('reports a non-negative age after a successful scrape', function (): void {
    // Having a provider that answers a valid search.
    Http::fake([
        '*' => Http::response(kayakFixtureHtml('results-valid.html'), 200),
    ]);

    $this->getJson(flightSearchUrl())->assertOk();

    // When the health endpoint is called after the scrape.
    $response = $this->getJson('/health');

    // Then it reports a recent, non-negative age.
    $response->assertOk();

    expect($response->json('lastScrapeAgeSeconds'))
        ->toBeInt()
        ->toBeGreaterThanOrEqual(0)
        ->toBeLessThan(60);
});

it('never triggers a scrape of its own', function (): void {
    // Having a provider that would answer if called.
    Http::fake([
        '*' => Http::response(kayakFixtureHtml('results-valid.html'), 200),
    ]);

    // When only the health endpoint is called.
    $this->getJson('/health')->assertOk();

    // Then no upstream request was made.
    Http::assertNothingSent();
});
