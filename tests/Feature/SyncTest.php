<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\ErrorLog;
use App\Models\SyncJob;
use App\Models\Transaction;
use App\Services\SyncService;
use Illuminate\Support\Facades\Http;

class SyncTest extends HubTestCase
{
    private function awinRow(string $status = 'pending', float $amount = 4.5): array
    {
        return [['id' => 1, 'advertiserName' => 'Desk Co', 'commissionAmount' => ['amount' => $amount, 'currency' => 'GBP'],
            'commissionStatus' => $status, 'transactionDate' => now()->subDays(2)->format('Y-m-d\TH:i:s')]];
    }

    public function test_sync_is_idempotent_and_converts_currency(): void
    {
        $this->rate('EUR', 'GBP', 0.85, now()->subDays(10)->toDateString());
        $this->rate('EUR', 'USD', 1.10, now()->subDays(10)->toDateString());
        Http::fake(['api.awin.com/*' => Http::sequence()
            ->push($this->awinRow())->push([])
            ->push($this->awinRow('approved'))->push([])]);

        $c = $this->connection('awin', 'awin', ['publisher_id' => '9'], ['token' => 't']);
        $job = SyncJob::create(['connection_id' => $c->id, 'type' => 'transactions', 'window_days' => 40]);
        $service = app(SyncService::class);

        $first = $service->run($job);
        $second = $service->run($job->fresh());

        $this->assertSame('success', $first->status);
        $this->assertSame(1, Transaction::count());
        $t = Transaction::first();
        $this->assertSame('approved', $t->status);
        $this->assertSame(1, $second->rows_changed);
        $this->assertEqualsWithDelta(4.5 * 1.10 / 0.85, (float) $t->commission_reporting, 0.001);
        $this->assertSame('green', $c->fresh()->health);
        $this->assertNull($job->fresh()->cursor);
        $this->assertNotNull($job->fresh()->next_run_at);
    }

    public function test_failure_keeps_cursor_logs_error_and_alerts_once_on_red(): void
    {
        Http::fake(['api.awin.com/*' => Http::response(['description' => 'bad token'], 401)]);
        $c = $this->connection('awin', 'awin', ['publisher_id' => '9'], ['token' => 't']);
        $job = SyncJob::create(['connection_id' => $c->id, 'type' => 'transactions', 'window_days' => 10]);

        $run = app(SyncService::class)->run($job);
        app(SyncService::class)->run($job->fresh());

        $this->assertSame('failed', $run->status);
        $this->assertSame('expired', $c->fresh()->status);
        $this->assertSame('red', $c->fresh()->health);
        $this->assertSame(2, ErrorLog::where('connection_id', $c->id)->count());
        $this->assertSame(1, AlertEvent::count(), 'alert only when the connection turns red, not on every run');
    }

    public function test_long_ranges_are_split_into_network_windows(): void
    {
        Http::fake(['api.awin.com/*' => Http::response([])]);
        $c = $this->connection('awin', 'awin', ['publisher_id' => '9'], ['token' => 't']);
        $job = SyncJob::create(['connection_id' => $c->id, 'type' => 'transactions', 'window_days' => 90]);

        app(SyncService::class)->run($job);

        Http::assertSentCount(3); // 90 days / 31-day windows
    }

    public function test_sync_due_command_runs_due_jobs(): void
    {
        Http::fake(['api.awin.com/*' => Http::response([])]);
        $c = $this->connection('awin', 'awin', ['publisher_id' => '9'], ['token' => 't']);
        SyncJob::create(['connection_id' => $c->id, 'type' => 'transactions', 'window_days' => 5, 'next_run_at' => now()->subMinute()]);
        SyncJob::create(['connection_id' => $c->id, 'type' => 'programs', 'next_run_at' => now()->addDay()]);

        $this->artisan('hub:sync-due', ['--now' => true])->expectsOutputToContain('1 sync jobs started')->assertSuccessful();
    }
}
