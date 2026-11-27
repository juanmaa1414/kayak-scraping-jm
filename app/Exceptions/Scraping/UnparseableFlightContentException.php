<?php

declare(strict_types=1);

namespace App\Exceptions\Scraping;

/**
 * The provider returned HTML that is blocked, empty, or lacks the data needed
 * to build a complete flight record.
 */
final class UnparseableFlightContentException extends ScrapingException
{
}
