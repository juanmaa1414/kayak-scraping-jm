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
     * Structured facts attached to the WARN log entry. Nullable fields stay
     * present so every failure entry has the same shape.
     *
     * @return array<string, int|float|string|null>
     */
    public function context(): array
    {
        $context = [
            'provider' => $this->provider,
            'reason' => $this->reason,
            'exception' => static::class,
            'message' => $this->getMessage(),
            'http_status' => $this->httpStatus,
            'attempts' => $this->attempts,
            'latency_ms' => $this->latencyMs,
        ];

        return $context;
    }
}
