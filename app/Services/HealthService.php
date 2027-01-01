<?php

namespace App\Services;

use App\Models\Connection;
use App\Models\ErrorLog;
use App\Models\SyncRun;

/**
 * Green, amber or red per connection, with a one-line reason.
 * When a connection turns red, AlertService sends an alert once.
 */
class HealthService
{
    public function __construct(private AlertService $alerts) {}

    /** @return array{0: string, 1: string} colour and reason */
    public function evaluate(Connection $connection): array
    {
        if ($connection->driver === 'csv') {
            $last = SyncRun::where('connection_id', $connection->id)->latest('started_at')->first();

            return $last
                ? ['green', 'Last import '.$last->started_at->diffForHumans()]
                : ['grey', 'No CSV imported yet'];
        }

        if ($connection->status === 'expired') {
            return ['red', 'Sign-in failed: the key or token was refused'];
        }

        $expiring = $connection->credentials()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now()->addDays(3))
            ->first();
        if ($expiring) {
            return $expiring->expires_at->isPast()
                ? ['red', "Token {$expiring->key} has expired"]
                : ['amber', "Token {$expiring->key} expires ".$expiring->expires_at->diffForHumans()];
        }

        $errors = ErrorLog::where('connection_id', $connection->id)->where('created_at', '>=', now()->subDay())->count();
        $runs = SyncRun::where('connection_id', $connection->id)->where('started_at', '>=', now()->subDay())->count();

        if ($connection->status === 'error' && $errors >= 3) {
            return ['red', "{$errors} errors in the last 24 hours"];
        }

        $rotate = $connection->credentials()->whereNotNull('rotate_by')
            ->where('rotate_by', '<=', now()->addDays((int) config('hub.health.token_warning_days')))->first();
        if ($rotate) {
            return ['amber', "Rotate {$rotate->key} by ".$rotate->rotate_by->toFormattedDateString()];
        }

        if ($connection->status === 'error') {
            return ['amber', 'Last sync failed: '.mb_substr((string) $connection->last_error, 0, 120)];
        }

        if (! $connection->last_success_at) {
            return ['grey', 'Not synced yet'];
        }

        $staleHours = (int) config('hub.health.stale_after_hours');
        if ($connection->last_success_at->lt(now()->subHours($staleHours))) {
            return ['amber', 'No successful sync for '.$connection->last_success_at->diffForHumans(null, true)];
        }

        return ['green', $runs > 0 && $errors > 0
            ? "Synced, {$errors} retried errors today"
            : 'Synced '.$connection->last_success_at->diffForHumans()];
    }

    public function refresh(Connection $connection): string
    {
        $before = $connection->health;
        [$colour, $reason] = $this->evaluate($connection);
        $connection->forceFill(['health' => $colour, 'health_reason' => $reason])->saveQuietly();

        if ($colour === 'red' && $before !== 'red') {
            $this->alerts->send($connection, 'red', "{$connection->name} needs attention", $reason);
        }

        return $colour;
    }
}
