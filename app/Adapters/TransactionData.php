<?php

namespace App\Adapters;

use Carbon\CarbonImmutable;

final class TransactionData
{
    public function __construct(
        public readonly string $externalId,
        public readonly float $commission,
        public readonly string $currency,
        public readonly string $status,
        public readonly CarbonImmutable $eventAt,
        public readonly ?float $saleAmount = null,
        public readonly ?string $programName = null,
        public readonly ?string $subId = null,
        public readonly ?string $site = null,
        public readonly array $raw = [],
    ) {}

    /** Maps each network's status words onto pending, approved, reversed, paid. */
    public static function normaliseStatus(?string $status): string
    {
        $s = strtolower(trim((string) $status));

        return match (true) {
            in_array($s, ['approved', 'locked', 'closed', 'confirmed', 'valid', 'extended'], true) => 'approved',
            in_array($s, ['declined', 'deleted', 'reversed', 'rejected', 'cancelled', 'canceled', 'corrected', 'invalid'], true) => 'reversed',
            in_array($s, ['paid', 'settled'], true) => 'paid',
            default => 'pending',
        };
    }
}
