<?php

namespace App\Console\Commands;

use App\Jobs\RunSyncJob;
use App\Models\SyncJob;
use Illuminate\Console\Command;

class SyncDue extends Command
{
    protected $signature = 'hub:sync-due {--now : Run in this process instead of the queue}';

    protected $description = 'Start every sync job whose schedule is due';

    public function handle(): int
    {
        $due = SyncJob::with('connection')->where('paused', false)->get()
            ->filter(fn (SyncJob $job) => $job->isDue() && $job->connection->driver !== 'csv' && $job->connection->status !== 'draft');

        foreach ($due as $job) {
            $this->option('now') ? RunSyncJob::dispatchSync($job) : RunSyncJob::dispatch($job);
            $this->line("Started {$job->type} for {$job->connection->name}");
        }
        $this->info($due->count().' sync jobs started.');

        return self::SUCCESS;
    }
}
