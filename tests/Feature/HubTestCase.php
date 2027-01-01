<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\FxRate;
use App\Models\Network;
use App\Models\PublisherAccount;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

abstract class HubTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->seed(DirectorySeeder::class);
    }

    protected function connection(string $slug, string $driver, array $settings = [], array $secrets = []): Connection
    {
        $account = PublisherAccount::where('network_id', Network::where('slug', $slug)->value('id'))->firstOrFail();
        $connection = Connection::create([
            'publisher_account_id' => $account->id,
            'name' => ucfirst($driver).' test',
            'driver' => $driver,
            'auth_type' => 'api_key',
            'settings' => $settings,
            'status' => 'verified',
        ]);
        foreach ($secrets as $key => $value) {
            $connection->storeSecret($key, $value);
        }

        return $connection->fresh('credentials');
    }

    protected function rate(string $base, string $quote, float $rate, string $date = '2026-12-01'): void
    {
        FxRate::create(['date' => $date, 'base' => $base, 'quote' => $quote, 'rate' => $rate, 'source' => 'manual']);
    }
}
