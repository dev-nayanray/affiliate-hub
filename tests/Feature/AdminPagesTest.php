<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;

class AdminPagesTest extends HubTestCase
{
    public function test_admin_pages_load(): void
    {
        $this->connection('awin', 'awin', ['publisher_id' => '9'], ['token' => 'secret-token-value-1234']);
        $this->actingAs(User::factory()->create());

        foreach (['/admin', '/admin/networks', '/admin/networks/create', '/admin/networks/1/edit', '/admin/publisher-accounts', '/admin/categories',
            '/admin/connections', '/admin/connections/create', '/admin/connections/1/edit', '/admin/error-logs',
            '/admin/transactions', '/admin/fx-rates', '/admin/alert-events'] as $url) {
            $response = $this->get($url);
            $response->assertOk();
            $response->assertDontSee('secret-token-value');
        }
    }

    public function test_webhook_receiver_stores_events_and_rejects_unknown_tokens(): void
    {
        $c = $this->connection('awin', 'awin');
        $token = str_repeat('a', 40);
        $c->hasMany(WebhookEndpoint::class)->create(['path_token' => $token]);

        $this->post("/hooks/{$token}?order=1&token=abc", ['x' => 1])->assertNoContent();
        $this->post('/hooks/'.str_repeat('b', 40))->assertNotFound();
        $this->assertSame('[removed]', WebhookEvent::first()->query['token']);
    }
}
