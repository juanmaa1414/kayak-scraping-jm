<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\ScrapingProvider;
use App\Exceptions\Scraping\ScrapingException;
use App\Support\Kayak\KayakResultsUrlBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

/**
 * Dev-only probe: scrapes one route/date pair through the configured provider
 * and stores the raw HTML as a timestamped artifact.
 *
 * The provider's free tier is finite, so the stored file is the source of
 * truth for later inspection and for parser fixtures. Re-reading a probe
 * never performs another network call.
 */
#[AsCommand(name: 'scrape:probe', description: 'Store a raw provider response for a route/date pair')]
final class ScrapeProbeCommand extends Command
{
    protected $signature = 'scrape:probe
        {--origin=AGP : Origin IATA code}
        {--destination=MAD : Destination IATA code}
        {--departure-date= : Departure date (YYYY-MM-DD); defaults to three months ahead}
        {--return-date= : Return date (YYYY-MM-DD); defaults to three days after departure}';

    public function handle(
        ScrapingProvider $provider,
        KayakResultsUrlBuilder $urlBuilder,
    ): int {
        if ($this->laravel->isProduction()) {
            $this->components->error('The probe command is disabled in production.');

            return self::FAILURE;
        }

        $origin = strtoupper((string) $this->option('origin'));
        $destination = strtoupper((string) $this->option('destination'));

        try {
            $departureDate = $this->resolveDate('departure-date');
            $returnDate = $this->resolveDate('return-date', $departureDate->addDays(3));
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $url = $urlBuilder->build($origin, $destination, $departureDate->toDateString(), $returnDate->toDateString());

        $this->components->info(sprintf('Requesting %s -> %s (%s / %s) through %s.', $origin, $destination, $departureDate->toDateString(), $returnDate->toDateString(), (string) config('flights.provider')));

        try {
            $html = $provider->fetchHtml($url);
        } catch (ScrapingException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $path = $this->storeProbe($html, $origin, $destination, $departureDate, $returnDate);

        $this->components->info(sprintf('Stored provider probe at %s (%d bytes).', $path, strlen($html)));

        return self::SUCCESS;
    }

    private function resolveDate(string $option, ?CarbonImmutable $default = null): CarbonImmutable
    {
        $value = $this->option($option);

        if ($value === null || $value === '') {
            return $default ?? CarbonImmutable::now()->addMonths(3)->startOfDay();
        }

        $date = CarbonImmutable::createFromFormat('Y-m-d', (string) $value);

        if ($date === false) {
            throw new \InvalidArgumentException(sprintf('The --%s option must use the YYYY-MM-DD format.', $option));
        }

        return $date->startOfDay();
    }

    private function storeProbe(
        string $html,
        string $origin,
        string $destination,
        CarbonImmutable $departureDate,
        CarbonImmutable $returnDate,
    ): string {
        $directory = storage_path('app/scraping-probes');
        File::ensureDirectoryExists($directory);

        $timestamp = CarbonImmutable::now()->format('Ymd_His_u');
        $filename = sprintf(
            '%s_%s-%s_%s_%s.html',
            $timestamp,
            $origin,
            $destination,
            $departureDate->toDateString(),
            $returnDate->toDateString(),
        );

        $path = $directory.DIRECTORY_SEPARATOR.$filename;
        File::put($path, $html);

        return $path;
    }
}
