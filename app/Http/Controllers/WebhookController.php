<?php

namespace App\Http\Controllers;

use App\Models\WebhookEndpoint;
use App\Support\Scrubber;
use Illuminate\Http\Request;

/**
 * Receives postbacks and webhooks. Events are stored first and processed later,
 * so a burst from a network never loses data. Unknown tokens get a 404.
 */
class WebhookController
{
    public function __invoke(Request $request, string $token)
    {
        $endpoint = WebhookEndpoint::where('path_token', $token)->first();
        abort_unless($endpoint, 404);

        $endpoint->events()->create([
            'headers' => Scrubber::array(collect($request->headers->all())->map(fn ($v) => implode(', ', $v))->all()),
            'raw_body' => mb_substr($request->getContent(), 0, 65535),
            'query' => Scrubber::array($request->query()),
            'verified' => false,
        ]);
        $endpoint->update(['last_received_at' => now()]);

        return response()->noContent();
    }
}
