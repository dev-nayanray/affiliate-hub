<?php

namespace Tests\Feature;

use App\Models\ErrorLog;
use App\Support\Scrubber;

class ScrubberTest extends HubTestCase
{
    public function test_tokens_never_reach_the_error_log(): void
    {
        $log = ErrorLog::create([
            'message' => 'Failed with Authorization: Bearer eyJhbGciOiJIUzI1 and api_key=XYZ123',
            'endpoint' => 'https://api.impact.com/Mediapartners/IRsecretSID/Actions?token=abc&PageSize=10',
            'context' => ['auth_token' => 'hunter2', 'nested' => ['secret' => 's']],
        ]);

        $this->assertStringNotContainsString('eyJhbGciOiJIUzI1', $log->message);
        $this->assertStringNotContainsString('XYZ123', $log->message);
        $this->assertStringNotContainsString('IRsecretSID', $log->endpoint);
        $this->assertStringNotContainsString('abc', $log->endpoint);
        $this->assertSame('[removed]', $log->context['auth_token']);
        $this->assertSame('[removed]', $log->context['nested']['secret']);
        $this->assertSame('Basic [removed]', Scrubber::text('Basic dXNlcjpwYXNz'));
    }
}
