<?php

declare(strict_types=1);

namespace App\Exceptions\Scraping;

/**
 * The provider did not answer within the configured timeout.
 */
final class ProviderTimeoutException extends ProviderTransportException
{
}
