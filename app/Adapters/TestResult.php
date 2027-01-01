<?php

namespace App\Adapters;

final class TestResult
{
    public function __construct(public readonly bool $ok, public readonly string $message) {}
}
