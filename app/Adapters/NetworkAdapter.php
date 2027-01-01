<?php

namespace App\Adapters;

use App\Models\Connection;
use Carbon\CarbonImmutable;

interface NetworkAdapter
{
    /** The secrets this driver needs, key => label, used to build the connect form. */
    public static function credentialFields(): array;

    /** Non-secret settings this driver needs, key => label. */
    public static function settingFields(): array;

    /** The largest date range one request may ask for. */
    public function maxWindowDays(): int;

    public function testConnection(Connection $connection): TestResult;

    /** @return iterable<TransactionData> */
    public function fetchTransactions(Connection $connection, CarbonImmutable $from, CarbonImmutable $to): iterable;

    /** @return iterable<ProgramData> */
    public function fetchPrograms(Connection $connection): iterable;
}
