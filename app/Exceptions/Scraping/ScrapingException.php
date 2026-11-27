<?php

declare(strict_types=1);

namespace App\Exceptions\Scraping;

use RuntimeException;
use Throwable;

/**
 * Base type for every failure produced by the scraping seam.
 *
 * Carries the structured facts the HTTP exception handler needs to render the
 * uniform error body and emit the single typed WARN trail entry.
 */
abstract class ScrapingException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $reason,
        public readonly string $provider,
        public readonly ?int $httpStatus = null,
        public readonly int $attempts = 1,
        public readonly ?float $latencyMs = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Structured context attached to the WARN log entry.
     *
     * @return array<string, int|float|string>
     */
    public function context(): array
    {
        $context = [
            'provider' => $this->provider,
            'reason' => $this->reason,
            'attempts' => $this->attempts,
        ];

        if ($this->httpStatus !== null) {
            $context['http_status'] = $this->httpStatus;
        }

        if ($this->latencyMs !== null) {
            $context['latency_ms'] = $this->latencyMs;
        }

        return $context;
    }
}
