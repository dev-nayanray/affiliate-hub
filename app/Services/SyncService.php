<?php

namespace App\Services;

use App\Exceptions\AdapterException;
use App\Exceptions\RateLimitedException;
use App\Models\Connection;
use App\Models\ErrorLog;
use App\Models\Program;
use App\Models\SyncJob;
use App\Models\SyncRun;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Runs one sync job. Long ranges are split into the network's largest allowed window,
 * and the cursor is saved after each window, so a failure resumes where it stopped.
 */
class SyncService
{
    public function __construct(private TransactionWriter $writer, private HealthService $health) {}

    public function run(SyncJob $job, int $attempt = 1): SyncRun
    {
        $connection = $job->connection()->with('credentials', 'publisherAccount')->firstOrFail();
        $run = SyncRun::create([
            'sync_job_id' => $job->id,
            'connection_id' => $connection->id,
            'type' => $job->type,
            'status' => 'running',
            'started_at' => now(),
        ]);

        try {
            match ($job->type) {
                'transactions' => $this->syncTransactions($job, $connection, $run),
                'programs' => $this->syncPrograms($connection, $run),
                default => throw new AdapterException("Unknown sync type {$job->type}"),
            };

            $run->update(['status' => 'success', 'finished_at' => now()]);
            $connection->update(['last_success_at' => now(), 'last_error' => null, 'status' => 'verified']);
            $job->cursor = null;
        } catch (RateLimitedException $e) {
            $run->update(['status' => 'partial', 'finished_at' => now(), 'message' => "Waiting {$e->retryAfter}s for the rate limit"]);
            $this->logError($connection, $run, $job->type, $e, $attempt);
            $job->last_run_at = now();
            $job->save();
            throw $e; // the queued job releases itself and retries later
        } catch (Throwable $e) {
            $run->update(['status' => 'failed', 'finished_at' => now(), 'error_count' => $run->error_count + 1, 'message' => mb_substr($e->getMessage(), 0, 500)]);
            $this->logError($connection, $run, $job->type, $e, $attempt);
            $connection->update([
                'last_error' => mb_substr($e->getMessage(), 0, 500),
                'status' => ($e instanceof AdapterException && $e->authProblem) ? 'expired' : 'error',
            ]);
        } finally {
            $job->last_run_at = now();
            $job->scheduleNext();
            $job->save();
            $this->health->refresh($connection->fresh());
        }

        return $run->fresh();
    }

    private function syncTransactions(SyncJob $job, Connection $connection, SyncRun $run): void
    {
        $adapter = $connection->adapter();
        $end = CarbonImmutable::now('UTC');
        $start = isset($job->cursor['next_from'])
            ? CarbonImmutable::parse($job->cursor['next_from'])
            : $end->subDays(max(1, $job->window_days));

        $step = max(1, $adapter->maxWindowDays());
        for ($from = $start; $from->lt($end); $from = $to) {
            $to = $from->addDays($step)->min($end);

            foreach ($adapter->fetchTransactions($connection, $from, $to) as $transaction) {
                $run->rows_in++;
                if ($this->writer->write($connection, $transaction)) {
                    $run->rows_changed++;
                }
            }

            $run->save();
            $job->cursor = ['next_from' => $to->toIso8601String()];
            $job->save();
        }
    }

    private function syncPrograms(Connection $connection, SyncRun $run): void
    {
        foreach ($connection->adapter()->fetchPrograms($connection) as $p) {
            $run->rows_in++;
            $program = Program::updateOrCreate(
                ['connection_id' => $connection->id, 'external_id' => $p->externalId],
                ['name' => $p->name, 'status' => $p->status, 'website' => $p->website, 'country' => $p->country, 'raw' => $p->raw],
            );
            if ($program->wasRecentlyCreated || $program->wasChanged()) {
                $run->rows_changed++;
            }
        }
        $run->save();
    }

    private function logError(Connection $connection, SyncRun $run, string $type, Throwable $e, int $attempt): void
    {
        ErrorLog::create([
            'connection_id' => $connection->id,
            'sync_run_id' => $run->id,
            'job_type' => $type,
            'endpoint' => $e instanceof AdapterException ? $e->endpoint : null,
            'http_status' => $e instanceof AdapterException ? $e->httpStatus : ($e instanceof RateLimitedException ? 429 : null),
            'code' => class_basename($e),
            'message' => $e->getMessage(),
            'request_id' => $e instanceof AdapterException ? $e->requestId : null,
            'retries' => max(0, $attempt - 1),
        ]);
    }
}
