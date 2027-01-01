<?php

namespace App\Console\Commands;

use App\Support\CredentialVault;
use Illuminate\Console\Command;

class MakeKey extends Command
{
    protected $signature = 'hub:make-key {--version-number=1}';

    protected $description = 'Print a new key for HUB_CREDENTIAL_KEYS (keep it out of the database and the repo)';

    public function handle(): int
    {
        $this->line('HUB_CREDENTIAL_KEYS="'.$this->option('version-number').':'.CredentialVault::generateKey().'"');
        $this->comment('To rotate: add the new key with a higher number, keep the old one, then run php artisan hub:rotate-keys.');

        return self::SUCCESS;
    }
}
