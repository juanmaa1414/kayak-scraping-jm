<?php

declare(strict_types=1);

namespace App\DTOs;

/**
 * An airport as exposed in the normalized flight response.
 */
final readonly class Airport
{
    public function __construct(
        public string $code,
        public string $city,
    ) {
    }

    /**
     * @param array{code: string, city: string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            code: $data['code'],
            city: $data['city'],
        );
    }

    /**
     * @return array{code: string, city: string}
     */
    public function toArray(): array
    {
        $airport = [
            'code' => $this->code,
            'city' => $this->city,
        ];

        return $airport;
    }
}
