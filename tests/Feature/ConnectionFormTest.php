<?php

namespace Tests\Feature;

use App\Filament\Resources\ConnectionResource\Pages\CreateConnection;
use App\Filament\Resources\ConnectionResource\Pages\EditConnection;
use App\Filament\Resources\ConnectionResource\Pages\ListConnections;
use App\Models\Connection;
use App\Models\Network;
use App\Models\SyncJob;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class ConnectionFormTest extends HubTestCase
{
    public function test_connecting_a_network_stores_secrets_encrypted_and_creates_sync_jobs(): void
    {
        $this->actingAs(User::factory()->create());
        $accountId = Network::where('slug', 'impact')->first()->publisherAccount->id;

        Livewire::test(CreateConnection::class)
            ->fillForm([
                'publisher_account_id' => $accountId,
                'name' => 'Impact main',
                'driver' => 'impact',
                'report_timezone' => 'UTC',
                'secrets' => ['account_sid' => 'IRsid12345', 'auth_token' => 'impact-token-abcd'],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertSet('data.secrets', []);

        $c = Connection::firstOrFail();
        $this->assertSame('basic', $c->auth_type);
        $this->assertSame('impact-token-abcd', $c->secret('auth_token'));
        $this->assertSame('••••abcd', $c->credentials->firstWhere('key', 'auth_token')->masked_hint);
        $this->assertSame(2, SyncJob::where('connection_id', $c->id)->count());

        // Editing with the secret fields blank keeps the stored values.
        Livewire::test(EditConnection::class, ['record' => $c->getRouteKey()])
            ->fillForm(['name' => 'Impact renamed'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('impact-token-abcd', $c->fresh()->secret('auth_token'));
    }

    public function test_test_action_marks_the_connection_verified(): void
    {
        $this->actingAs(User::factory()->create());
        Http::fake(['api.awin.com/accounts' => Http::response(['accounts' => [['accountId' => 42, 'accountName' => 'DeskStack']]])]);
        $c = $this->connection('awin', 'awin', ['publisher_id' => '42'], ['token' => 'tok']);
        $c->update(['status' => 'draft']);

        Livewire::test(ListConnections::class)->callTableAction('test', $c)->assertNotified('Connected to Awin account DeskStack.');

        $this->assertSame('verified', $c->fresh()->status);
    }
}
