<?php

namespace App\Adapters;

use App\Exceptions\AdapterException;
use App\Exceptions\RateLimitedException;
use App\Models\Connection;
use App\Support\RateLimitGate;
use App\Support\Scrubber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

abstract class HttpAdapter implements NetworkAdapter
{
    public function __construct(protected RateLimitGate $gate) {}

    abstract protected function client(Connection $connection): PendingRequest;

    /** Sends one request through the rate limit gate and turns failures into clear exceptions. */
    protected function send(Connection $connection, string $method, string $url, array $options = [], string $group = 'general'): Response
    {
        $blockKey = "hub-rate-block:{$connection->id}:{$group}";
        if ($until = Cache::get($blockKey)) {
            throw new RateLimitedException(max(1, (int) $until - time()), 'Network said no requests left until reset');
        }

        $this->gate->acquire($connection, $group);

        try {
            // Guzzle replaces a URL's own query string with an empty 'query' option, so drop it.
            if (array_key_exists('query', $options) && $options['query'] === []) {
                unset($options['query']);
            }
            $response = $this->client($connection)->send($method, $url, $options);
        } catch (ConnectionException $e) {
            throw new AdapterException('Could not reach the network: '.Scrubber::text($e->getMessage()), null, Scrubber::url($url));
        }

        $this->rememberRemaining($response, $blockKey);

        if ($response->status() === 429) {
            $retry = (int) ($response->header('Retry-After') ?: 60);
            throw new RateLimitedException(max(1, $retry), 'Network returned 429 Too Many Requests');
        }

        if ($response->failed()) {
            throw new AdapterException(
                message: $this->errorMessage($response),
                httpStatus: $response->status(),
                endpoint: Scrubber::url($url),
                requestId: $response->header('X-Request-Id') ?: $response->header('x-amzn-RequestId') ?: null,
                authProblem: in_array($response->status(), [401, 403], true),
            );
        }

        return $response;
    }

    /** Honour RateLimit-Remaining / RateLimit-Reset headers where a network sends them (Impact does). */
    private function rememberRemaining(Response $response, string $blockKey): void
    {
        $remaining = $response->header('RateLimit-Remaining');
        $reset = $response->header('RateLimit-Reset');
        if ($remaining !== '' && $remaining !== null && (int) $remaining <= 0 && is_numeric($reset)) {
            Cache::put($blockKey, time() + (int) $reset, (int) $reset);
        }
    }

    private function errorMessage(Response $response): string
    {
        $json = $response->json();
        $detail = is_array($json)
            ? ($json['description'] ?? $json['message'] ?? $json['Message'] ?? $json['error'] ?? json_encode($json))
            : mb_substr((string) $response->body(), 0, 300);

        return Scrubber::text("HTTP {$response->status()}: ".(is_string($detail) ? $detail : json_encode($detail)));
    }
}
