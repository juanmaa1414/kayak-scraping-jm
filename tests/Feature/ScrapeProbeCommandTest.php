<?php

declare(strict_types=1);

use App\Contracts\ScrapingProvider;
use Illuminate\Support\Facades\File;

it('stores a timestamped raw provider response without a network call', function (): void {
    // Having a provider that returns a known page directly.
    $provider = new class implements ScrapingProvider
    {
        public string $requestedUrl = '';

        public function fetchHtml(string $url): string
        {
            $this->requestedUrl = $url;

            return '<html><body>probe result</body></html>';
        }
    };

    $this->app->instance(ScrapingProvider::class, $provider);

    $probesDirectory = storage_path('app/scraping-probes');
    $filesBefore = File::exists($probesDirectory)
        ? collect(File::files($probesDirectory))->map->getFilename()->all()
        : [];

    try {
        // When the probe command runs for a route/date pair.
        $this->artisan('scrape:probe', [
            '--origin' => 'AGP',
            '--destination' => 'MAD',
            '--departure-date' => '2027-03-12',
            '--return-date' => '2027-03-15',
        ])->assertSuccessful();

        // Then it requested the Kayak results URL through the provider.
        expect($provider->requestedUrl)->toBe(
            'https://www.kayak.com/flights/AGP-MAD/2027-03-12/2027-03-15?ucs=n8pldp&sort=bestflight_a'
        );

        // And stored the raw HTML in a new timestamped artifact.
        $newFiles = collect(File::files($probesDirectory))
            ->filter(fn (SplFileInfo $file): bool => ! in_array($file->getFilename(), $filesBefore, true));

        expect($newFiles)->toHaveCount(1);

        $probe = $newFiles->first();
        expect($probe->getExtension())->toBe('html')
            ->and(File::get($probe->getPathname()))->toBe('<html><body>probe result</body></html>');
    } finally {
        foreach (File::files($probesDirectory) as $file) {
            if (! in_array($file->getFilename(), $filesBefore, true)) {
                File::delete($file->getPathname());
            }
        }
    }
});
