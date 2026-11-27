<?php

declare(strict_types=1);

namespace App\Exceptions\Scraping;

/**
 * The provider answered with a non-2xx HTTP status.
 */
final class ProviderHttpException extends ScrapingException
{
}
