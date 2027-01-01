<?php

namespace App\Console\Commands;

use App\Services\FxService;
use App\Services\TransactionWriter;
use Illuminate\Console\Command;

class FxFetch extends Command
{
    protected $signature = 'hub:fx-fetch';

    protected $description = 'Fetch ECB daily exchange rates, then convert transactions that had no rate';

    public function handle(FxService $fx, TransactionWriter $writer): int
    {
        $this->info($fx->fetchEcb().' rates stored from the ECB.');
        $this->info($writer->reconvertMissing().' transactions converted.');

        return self::SUCCESS;
    }
}
