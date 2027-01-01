<?php

namespace App\Console\Commands;

use App\Models\Connection;
use App\Services\HealthService;
use Illuminate\Console\Command;

class HealthCheck extends Command
{
    protected $signature = 'hub:health';

    protected $description = 'Recalculate every connection\'s health and alert on new red ones';

    public function handle(HealthService $health): int
    {
        Connection::with('credentials')->each(function (Connection $c) use ($health) {
            $colour = $health->refresh($c);
            $this->line(str_pad($colour, 6).$c->name.': '.$c->fresh()->health_reason);
        });

        return self::SUCCESS;
    }
}
