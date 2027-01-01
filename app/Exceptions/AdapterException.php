<?php

namespace App\Exceptions;

use RuntimeException;

class AdapterException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?string $endpoint = null,
        public readonly ?string $requestId = null,
        public readonly bool $authProblem = false,
    ) {
        parent::__construct($message);
    }
}
