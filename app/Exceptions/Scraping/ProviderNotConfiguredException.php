<?php

declare(strict_types=1);

namespace App\Exceptions\Scraping;

/**
 * The provider credentials or endpoint are missing from the environment.
 *
 * This is a project-side configuration error, so it is never retried and is
 * rendered as a 500 rather than a provider-failure 502.
 */
final class ProviderNotConfiguredException extends ScrapingException
{
}
