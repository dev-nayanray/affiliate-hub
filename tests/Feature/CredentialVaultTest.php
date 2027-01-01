<?php

namespace Tests\Feature;

use App\Models\Credential;
use App\Support\CredentialVault;
use Illuminate\Support\Facades\DB;

class CredentialVaultTest extends HubTestCase
{
    public function test_secrets_are_encrypted_masked_and_decrypt_back(): void
    {
        $c = $this->connection('awin', 'awin', ['publisher_id' => '123'], ['token' => 'abcd-secret-token-9876']);

        $stored = DB::table('credentials')->where('connection_id', $c->id)->first();
        $this->assertStringNotContainsString('secret-token', $stored->ciphertext);
        $this->assertSame('••••9876', $stored->masked_hint);
        $this->assertSame('abcd-secret-token-9876', $c->secret('token'));
        $this->assertArrayNotHasKey('ciphertext', Credential::first()->toArray());
    }

    public function test_keys_rotate_to_the_newest_version(): void
    {
        $c = $this->connection('awin', 'awin', [], ['token' => 'rotate-me-please']);
        $old = config('hub.credential_keys');
        config(['hub.credential_keys' => $old.',2:'.CredentialVault::generateKey()]);
        $this->app->forgetInstance(CredentialVault::class);

        $this->artisan('hub:rotate-keys')->assertSuccessful();

        $this->assertSame(2, Credential::first()->key_version);
        $this->assertSame('rotate-me-please', $c->fresh()->secret('token'));
    }
}
