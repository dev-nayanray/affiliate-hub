<?php

namespace Tests\Feature;

use App\Exceptions\AdapterException;
use App\Exceptions\RateLimitedException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class AdaptersTest extends HubTestCase
{
    public function test_awin_transactions_are_mapped(): void
    {
        Http::fake(['api.awin.com/publishers/555/transactions/*' => Http::response([[
            'id' => 991, 'advertiserId' => 7, 'commissionAmount' => ['amount' => 4.5, 'currency' => 'GBP'],
            'saleAmount' => ['amount' => 90, 'currency' => 'GBP'], 'commissionStatus' => 'approved',
            'transactionDate' => '2026-12-20T10:00:00', 'clickRefs' => ['clickRef' => 'post-17'], 'paidToPublisher' => false,
        ]])]);

        $c = $this->connection('awin', 'awin', ['publisher_id' => '555'], ['token' => 'awin-token-1234']);
        $rows = iterator_to_array($c->adapter()->fetchTransactions($c, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31')));

        $this->assertCount(1, $rows);
        $this->assertSame('991', $rows[0]->externalId);
        $this->assertSame(4.5, $rows[0]->commission);
        $this->assertSame('GBP', $rows[0]->currency);
        $this->assertSame('approved', $rows[0]->status);
        $this->assertSame('post-17', $rows[0]->subId);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer awin-token-1234') && str_contains($r->url(), 'timezone=UTC'));
    }

    public function test_impact_follows_next_pages_and_uses_basic_auth(): void
    {
        Http::fake([
            'api.impact.com/Mediapartners/SID1/Actions?ActionDateStart*' => Http::response([
                'Actions' => [['Id' => 'a1', 'Payout' => '2.00', 'Currency' => 'USD', 'State' => 'PENDING', 'EventDate' => '2026-12-10T08:00:00-05:00', 'CampaignName' => 'Acme']],
                '@nextpageuri' => '/Mediapartners/SID1/Actions?Page=2&PageSize=1000',
            ]),
            'api.impact.com/Mediapartners/SID1/Actions?Page=2*' => Http::response([
                'Actions' => [['Id' => 'a2', 'Payout' => '3.00', 'Currency' => 'EUR', 'State' => 'REVERSED', 'EventDate' => '2026-12-11T08:00:00Z']],
                '@nextpageuri' => '',
            ]),
        ]);

        $c = $this->connection('impact', 'impact', [], ['account_sid' => 'SID1', 'auth_token' => 'tok-abcdef']);
        $rows = iterator_to_array($c->adapter()->fetchTransactions($c, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31')), false);

        $this->assertCount(2, $rows);
        $this->assertSame('reversed', $rows[1]->status);
        $this->assertSame('2026-12-10 13:00:00', $rows[0]->eventAt->format('Y-m-d H:i:s'));
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Basic '.base64_encode('SID1:tok-abcdef')));
    }

    public function test_cj_pages_with_since_commission_id(): void
    {
        Http::fakeSequence('commissions.api.cj.com/*')
            ->push(['data' => ['publisherCommissions' => ['payloadComplete' => false, 'maxCommissionId' => 'c1', 'records' => [
                ['commissionId' => 'c1', 'actionStatus' => 'new', 'pubCommissionAmountUsd' => 1.25, 'eventDate' => '2026-12-05T00:00:00Z', 'advertiserName' => 'X'],
            ]]]])
            ->push(['data' => ['publisherCommissions' => ['payloadComplete' => true, 'maxCommissionId' => 'c2', 'records' => [
                ['commissionId' => 'c2', 'actionStatus' => 'locked', 'pubCommissionAmountUsd' => 2.5, 'eventDate' => '2026-12-06T00:00:00Z'],
            ]]]]);

        $c = $this->connection('cj', 'cj', ['cid' => '7777'], ['token' => 'cj-personal-token']);
        $rows = iterator_to_array($c->adapter()->fetchTransactions($c, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31')), false);

        $this->assertCount(2, $rows);
        $this->assertSame('approved', $rows[1]->status);
        Http::assertSent(fn (Request $r) => str_contains($r['query'], 'sinceCommissionId: "c1"'));
    }

    public function test_429_becomes_rate_limited_with_retry_after(): void
    {
        Http::fake(['api.awin.com/*' => Http::response('slow down', 429, ['Retry-After' => '42'])]);
        $c = $this->connection('awin', 'awin', ['publisher_id' => '1'], ['token' => 't']);

        try {
            iterator_to_array($c->adapter()->fetchTransactions($c, CarbonImmutable::now()->subDay(), CarbonImmutable::now()));
            $this->fail('expected RateLimitedException');
        } catch (RateLimitedException $e) {
            $this->assertSame(42, $e->retryAfter);
        }
    }

    public function test_401_is_reported_as_an_auth_problem(): void
    {
        Http::fake(['api.awin.com/*' => Http::response(['description' => 'Invalid token'], 401)]);
        $c = $this->connection('awin', 'awin', ['publisher_id' => '1'], ['token' => 't']);

        $this->expectException(AdapterException::class);
        try {
            $c->adapter()->testConnection($c);
        } catch (AdapterException $e) {
            $this->assertTrue($e->authProblem);
            throw $e;
        }
    }

    public function test_local_rate_limit_rules_are_enforced(): void
    {
        Http::fake(['api.awin.com/*' => Http::response(['accounts' => [['accountId' => 1, 'accountName' => 'Me']]])]);
        $c = $this->connection('awin', 'awin', ['publisher_id' => '1'], ['token' => 't']);

        for ($i = 0; $i < 20; $i++) {
            $c->adapter()->testConnection($c); // Awin allows 20 a minute
        }
        $this->expectException(RateLimitedException::class);
        $c->adapter()->testConnection($c);
    }
}
