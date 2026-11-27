<?php

declare(strict_types=1);

namespace App\Exceptions\Scraping;

/**
 * The HTTP request to the provider could not be completed (DNS, connection,
 * TLS, or another transport-level failure).
 */
class ProviderTransportException extends ScrapingException
{
}
