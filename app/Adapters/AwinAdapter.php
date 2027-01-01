<?php

namespace App\Adapters;

use App\Exceptions\AdapterException;
use App\Models\Connection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Awin publisher API: bearer token made in the Awin dashboard, 20 calls a minute per user,
 * transaction lists limited to 31-day ranges.
 */
class AwinAdapter extends HttpAdapter
{
    public const BASE = 'https://api.awin.com';

    public static function credentialFields(): array
    {
        return ['token' => 'API token (Awin dashboard > API credentials)'];
    }

    public static function settingFields(): array
    {
        return ['publisher_id' => 'Publisher ID'];
    }

    public function maxWindowDays(): int
    {
        return 31;
    }

    protected function client(Connection $connection): PendingRequest
    {
        return Http::baseUrl($connection->api_base_url ?: self::BASE)
            ->withToken((string) $connection->secret('token'))
            ->acceptJson()
            ->timeout(60);
    }

    public function testConnection(Connection $connection): TestResult
    {
        $accounts = $this->send($connection, 'GET', '/accounts')->json('accounts') ?? [];
        $publisherId = (string) $connection->setting('publisher_id');
        $match = collect($accounts)->first(fn ($a) => (string) ($a['accountId'] ?? '') === $publisherId);

        if (! $match) {
            throw new AdapterException('The token works, but publisher ID '.$publisherId.' is not one of its accounts.');
        }

        return new TestResult(true, 'Connected to Awin account '.($match['accountName'] ?? $publisherId).'.');
    }

    public function fetchTransactions(Connection $connection, CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        $publisherId = $connection->setting('publisher_id');
        $rows = $this->send($connection, 'GET', "/publishers/{$publisherId}/transactions/", ['query' => [
            'startDate' => $from->utc()->format('Y-m-d\TH:i:s'),
            'endDate' => $to->utc()->format('Y-m-d\TH:i:s'),
            'timezone' => 'UTC',
            'dateType' => 'transaction',
        ]])->json() ?? [];

        foreach ($rows as $row) {
            yield new TransactionData(
                externalId: (string) $row['id'],
                commission: (float) data_get($row, 'commissionAmount.amount', 0),
                currency: (string) data_get($row, 'commissionAmount.currency', 'GBP'),
                status: ($row['paidToPublisher'] ?? false) ? 'paid' : TransactionData::normaliseStatus($row['commissionStatus'] ?? null),
                eventAt: CarbonImmutable::parse($row['transactionDate'] ?? 'now', 'UTC'),
                saleAmount: data_get($row, 'saleAmount.amount') !== null ? (float) data_get($row, 'saleAmount.amount') : null,
                programName: isset($row['advertiserName']) ? (string) $row['advertiserName'] : (isset($row['advertiserId']) ? 'Advertiser '.$row['advertiserId'] : null),
                subId: data_get($row, 'clickRefs.clickRef'),
                site: $row['publisherUrl'] ?? null,
                raw: $row,
            );
        }
    }

    public function fetchPrograms(Connection $connection): iterable
    {
        $publisherId = $connection->setting('publisher_id');
        $rows = $this->send($connection, 'GET', "/publishers/{$publisherId}/programmes", ['query' => ['relationship' => 'joined']])->json() ?? [];

        foreach ($rows as $row) {
            yield new ProgramData(
                externalId: (string) $row['id'],
                name: (string) ($row['name'] ?? 'Programme '.$row['id']),
                status: $row['status'] ?? 'joined',
                website: $row['displayUrl'] ?? null,
                country: data_get($row, 'primaryRegion.countryCode'),
                raw: $row,
            );
        }
    }
}
