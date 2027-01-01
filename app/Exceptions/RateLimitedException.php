<?php

namespace App\Exceptions;

use RuntimeException;

/** Thrown when a network limit is reached; the job is released and tried again after $retryAfter seconds. */
class RateLimitedException extends RuntimeException
{
    public function __construct(public readonly int $retryAfter, string $message = 'Rate limit reached')
    {
        parent::__construct($message);
    }
}
