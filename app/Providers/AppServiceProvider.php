<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\ScrapingProvider;
use App\Services\Parsing\KayakHtmlParser;
use App\Services\Scraping\FlightsScrapingBeeAdapter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ScrapingProvider::class, function (): ScrapingProvider {
            return new FlightsScrapingBeeAdapter(
                apiKey: (string) config('services.scrapingbee.api_key'),
                baseUrl: (string) config('services.scrapingbee.base_url'),
                timeoutSeconds: (int) config('services.scrapingbee.timeout'),
                renderJs: (bool) config('services.scrapingbee.render_js'),
                countryCode: (string) config('services.scrapingbee.country_code'),
                waitMilliseconds: (int) config('services.scrapingbee.wait_ms'),
                providerName: (string) config('flights.provider'),
            );
        });

        $this->app->singleton(KayakHtmlParser::class, function (): KayakHtmlParser {
            return new KayakHtmlParser(
                providerName: (string) config('flights.provider'),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
