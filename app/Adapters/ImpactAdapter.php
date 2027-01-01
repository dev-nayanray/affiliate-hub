<?php

namespace App\Adapters;

use App\Models\Connection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * impact.com partner API: HTTP Basic with Account SID and Auth Token (read-only scopes are enough).
 * Limits: 500/hour for actions and clicks, 1,000/hour general; RateLimit headers are honoured.
 */
class ImpactAdapter extends HttpAdapter
{
    public const BASE = 'https://api.impact.com';

    public static function credentialFields(): array
    {
        return ['account_sid' => 'Account SID', 'auth_token' => 'Auth Token (read-only scope is enough)'];
    }

    public static function settingFields(): array
    {
        return [];
    }

    public function maxWindowDays(): int
    {
        return 30;
    }

    protected function client(Connection $connection): PendingRequest
    {
        return Http::baseUrl(($connection->api_base_url ?: self::BASE).'/Mediapartners/'.$connection->secret('account_sid'))
            ->withBasicAuth((string) $connection->secret('account_sid'), (string) $connection->secret('auth_token'))
            ->acceptJson()
            ->timeout(60);
    }

    public function testConnection(Connection $connection): TestResult
    {
        $info = $this->send($connection, 'GET', '/CompanyInformation')->json();

        return new TestResult(true, 'Connected to impact.com as '.($info['CompanyName'] ?? 'your partner account').'.');
    }

    public function fetchTransactions(Connection $connection, CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        $url = '/Actions';
        $query = [
            'ActionDateStart' => $from->utc()->format('Y-m-d\TH:i:s\Z'),
            'ActionDateEnd' => $to->utc()->format('Y-m-d\TH:i:s\Z'),
            'PageSize' => 1000,
        ];

        while ($url) {
            $json = $this->send($connection, 'GET', $url, ['query' => $query], 'actions')->json() ?? [];

            foreach ($json['Actions'] ?? [] as $row) {
                yield new TransactionData(
                    externalId: (string) $row['Id'],
                    commission: (float) ($row['Payout'] ?? 0),
                    currency: (string) ($row['Currency'] ?? 'USD'),
                    status: TransactionData::normaliseStatus($row['State'] ?? null),
                    eventAt: CarbonImmutable::parse($row['EventDate'] ?? 'now')->utc(),
                    saleAmount: isset($row['Amount']) ? (float) $row['Amount'] : null,
                    programName: $row['CampaignName'] ?? null,
                    subId: $row['SubId1'] ?? null,
                    site: $row['ReferringDomain'] ?? null,
                    raw: $row,
                );
            }

            // Impact returns the next page as a path that already contains the query.
            $next = $json['@nextpageuri'] ?? '';
            $url = $next !== '' ? preg_replace('#^.*/Mediapartners/[^/]+#', '', $next) : null;
            $query = [];
        }
    }

    public function fetchPrograms(Connection $connection): iterable
    {
        $json = $this->send($connection, 'GET', '/Campaigns', ['query' => ['PageSize' => 1000]])->json() ?? [];

        foreach ($json['Campaigns'] ?? [] as $row) {
            yield new ProgramData(
                externalId: (string) $row['CampaignId'],
                name: (string) ($row['CampaignName'] ?? 'Campaign '.$row['CampaignId']),
                status: $row['ContractStatus'] ?? null,
                website: $row['CampaignUrl'] ?? null,
                raw: $row,
            );
        }
    }
}
