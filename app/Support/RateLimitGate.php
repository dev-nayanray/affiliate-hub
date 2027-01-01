<?php

namespace App\Support;

use App\Exceptions\RateLimitedException;
use App\Models\Connection;
use App\Models\RateLimitRule;
use Illuminate\Support\Facades\RateLimiter;

/**
 * One counter per connection and endpoint group, set from the network's rate_limit_rules.
 * When the budget is spent the caller gets RateLimitedException with the seconds to wait.
 */
class RateLimitGate
{
    public function acquire(Connection $connection, string $group = 'general'): void
    {
        $rule = RateLimitRule::query()
            ->where('network_id', $connection->networkId())
            ->whereIn('endpoint_group', [$group, 'general'])
            ->orderByRaw('endpoint_group = ? desc', [$group])
            ->first();

        if (! $rule) {
            return;
        }

        $key = "hub-rate:{$connection->id}:{$rule->endpoint_group}";
        if (RateLimiter::tooManyAttempts($key, $rule->max_requests)) {
            throw new RateLimitedException(max(1, RateLimiter::availableIn($key)));
        }
        RateLimiter::hit($key, $rule->window_seconds);
    }
}
