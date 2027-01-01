<?php

namespace App\Jobs;

use App\Exceptions\RateLimitedException;
use App\Models\SyncJob;
use App\Services\SyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunSyncJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 10;

    public int $maxExceptions = 3;

    public int $timeout = 1800;

    public function __construct(public SyncJob $syncJob)
    {
        // One queue per driver, so a slow network never blocks the others.
        $this->onQueue('sync-'.$syncJob->connection->driver);
    }

    public function uniqueId(): string
    {
        return (string) $this->syncJob->id;
    }

    public function handle(SyncService $sync): void
    {
        try {
            $sync->run($this->syncJob->fresh(), $this->attempts());
        } catch (RateLimitedException $e) {
            $this->release($e->retryAfter + 1);
        }
    }
}
