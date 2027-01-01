<?php

namespace App\Console\Commands;

use App\Models\Credential;
use App\Support\CredentialVault;
use Illuminate\Console\Command;

class RotateKeys extends Command
{
    protected $signature = 'hub:rotate-keys';

    protected $description = 'Re-encrypt every stored credential with the newest key in HUB_CREDENTIAL_KEYS';

    public function handle(CredentialVault $vault): int
    {
        $current = $vault->currentVersion();
        $count = 0;
        Credential::where('key_version', '!=', $current)->each(function (Credential $c) use ($vault, &$count) {
            [$cipher, $version] = $vault->encrypt($vault->decrypt($c->ciphertext, $c->key_version));
            $c->update(['ciphertext' => $cipher, 'key_version' => $version]);
            $count++;
        });
        $this->info("Re-encrypted {$count} credentials with key version {$current}. Old keys can now be removed.");

        return self::SUCCESS;
    }
}
