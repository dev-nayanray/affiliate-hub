<?php

namespace App\Adapters;

final class ProgramData
{
    public function __construct(
        public readonly string $externalId,
        public readonly string $name,
        public readonly ?string $status = null,
        public readonly ?string $website = null,
        public readonly ?string $country = null,
        public readonly array $raw = [],
    ) {}
}
