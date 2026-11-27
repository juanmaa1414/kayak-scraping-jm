<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Response Cache
    |--------------------------------------------------------------------------
    |
    | Each search result is cached for this many seconds, keyed by the four
    | search parameters. The default matches the one-hour requirement.
    |
    */

    'cache_ttl_seconds' => (int) env('CACHE_TTL_SECONDS', 3600),

    /*
    |--------------------------------------------------------------------------
    | Scraping Provider
    |--------------------------------------------------------------------------
    |
    | The selector is kept as a plain validated string; only ScrapingBee is
    | implemented behind the provider contract for this project.
    |
    */

    'provider' => env('SCRAPING_PROVIDER', 'scrapingbee'),

];
