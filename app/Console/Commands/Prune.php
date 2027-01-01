<?php

namespace App\Console\Commands;

use App\Models\ErrorLog;
use Illuminate\Console\Command;

class Prune extends Command
{
    protected $signature = 'hub:prune';

    protected $description = 'Delete error logs older than the retention period';

    public function handle(): int
    {
        $n = ErrorLog::where('created_at', '<', now()->subDays((int) config('hub.error_log_days')))->delete();
        $this->info("Deleted {$n} old error logs.");

        return self::SUCCESS;
    }
}
