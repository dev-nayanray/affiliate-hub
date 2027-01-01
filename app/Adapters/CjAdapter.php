<?php

namespace App\Adapters;

use App\Exceptions\AdapterException;
use App\Models\Connection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * CJ Affiliate: personal access token (Bearer) plus your CID.
 * Commissions come from the GraphQL Commission Detail API, 31-day ranges, up to 10,000 rows a page.
 */
class CjAdapter extends HttpAdapter
{
    public const COMMISSIONS_URL = 'https://commissions.api.cj.com/query';

    public static function credentialFields(): array
    {
        return ['token' => 'Personal access token (CJ Developer Portal)'];
    }

    public static function settingFields(): array
    {
        return ['cid' => 'Company ID (CID)'];
    }

    public function maxWindowDays(): int
    {
        return 31;
    }

    protected function client(Connection $connection): PendingRequest
    {
        return Http::withToken((string) $connection->secret('token'))->acceptJson()->timeout(90);
    }

    public function testConnection(Connection $connection): TestResult
    {
        $to = CarbonImmutable::now('UTC');
        iterator_to_array($this->fetchTransactions($connection, $to->subDay(), $to));

        return new TestResult(true, 'Connected to CJ for company '.$connection->setting('cid').'.');
    }

    public function fetchTransactions(Connection $connection, CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        $since = null;
        do {
            $json = $this->send($connection, 'POST', $connection->api_base_url ?: self::COMMISSIONS_URL, [
                'json' => ['query' => $this->query((string) $connection->setting('cid'), $from, $to, $since)],
            ], 'graphql')->json();

            if (! empty($json['errors'])) {
                throw new AdapterException('CJ: '.($json['errors'][0]['message'] ?? 'GraphQL error'));
            }

            $page = data_get($json, 'data.publisherCommissions', []);
            foreach ($page['records'] ?? [] as $row) {
                yield new TransactionData(
                    externalId: (string) $row['commissionId'],
                    commission: (float) ($row['pubCommissionAmountUsd'] ?? 0),
                    currency: 'USD',
                    status: TransactionData::normaliseStatus($row['actionStatus'] ?? null),
                    eventAt: CarbonImmutable::parse($row['eventDate'] ?? $row['postingDate'] ?? 'now')->utc(),
                    saleAmount: isset($row['saleAmountUsd']) ? (float) $row['saleAmountUsd'] : null,
                    programName: $row['advertiserName'] ?? null,
                    subId: $row['shopperId'] ?? null,
                    site: $row['websiteName'] ?? null,
                    raw: $row,
                );
            }

            $since = ($page['payloadComplete'] ?? true) ? null : ($page['maxCommissionId'] ?? null);
        } while ($since);
    }

    public function fetchPrograms(Connection $connection): iterable
    {
        // Advertiser lookup is a separate REST API (25 calls a minute); left for Stage 2.
        return [];
    }

    private function query(string $cid, CarbonImmutable $from, CarbonImmutable $to, ?string $since): string
    {
        $sinceArg = $since ? ', sinceCommissionId: "'.addslashes($since).'"' : '';

        return sprintf(
            '{ publisherCommissions(forPublishers: ["%s"], sincePostingDate: "%s", beforePostingDate: "%s"%s) { count payloadComplete maxCommissionId records { commissionId actionStatus advertiserName eventDate postingDate pubCommissionAmountUsd saleAmountUsd shopperId websiteName } } }',
            addslashes($cid),
            $from->utc()->format('Y-m-d\TH:i:s\Z'),
            $to->utc()->format('Y-m-d\TH:i:s\Z'),
            $sinceArg,
        );
    }
}
