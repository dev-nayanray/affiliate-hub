<?php

namespace App\Adapters;

use App\Models\Connection;
use Carbon\CarbonImmutable;

/** For networks with no API (Daraz and others): data comes in through CSV Import. */
class CsvAdapter implements NetworkAdapter
{
    public static function credentialFields(): array
    {
        return [];
    }

    public static function settingFields(): array
    {
        return ['default_currency' => 'Currency of the report (for example BDT)'];
    }

    public function maxWindowDays(): int
    {
        return 3650;
    }

    public function testConnection(Connection $connection): TestResult
    {
        return new TestResult(true, 'CSV connections need no test: upload a report with Import CSV.');
    }

    public function fetchTransactions(Connection $connection, CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        return [];
    }

    public function fetchPrograms(Connection $connection): iterable
    {
        return [];
    }
}
