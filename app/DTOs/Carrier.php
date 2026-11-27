<?php

declare(strict_types=1);

namespace App\DTOs;

/**
 * An airline as exposed in the normalized flight response.
 */
final readonly class Carrier
{
    public function __construct(
        public string $code,
        public string $name,
    ) {
    }

    /**
     * @param array{code: string, name: string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            code: $data['code'],
            name: $data['name'],
        );
    }

    /**
     * @return array{code: string, name: string}
     */
    public function toArray(): array
    {
        $carrier = [
            'code' => $this->code,
            'name' => $this->name,
        ];

        return $carrier;
    }
}
