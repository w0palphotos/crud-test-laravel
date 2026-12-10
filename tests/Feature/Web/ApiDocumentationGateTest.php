<?php

namespace Tests\Feature\Web;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiDocumentationGateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.turnstile.site_key', '1x00000000000000000000AA');
        config()->set('services.turnstile.secret_key', 'test-secret');
    }

    public function test_the_gate_rejects_a_forged_token_without_setting_a_session(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ]),
        ]);

        $this->post('/api/documentation/entry', [
            'cf-turnstile-response' => 'not-a-real-token',
        ])->assertSessionHasErrors('cf-turnstile-response');

        $this->assertFalse(session()->has('api_docs_until'));
    }

    public function test_the_gate_rejects_an_empty_token(): void
    {
        Http::preventStrayRequests();

        $this->post('/api/documentation/entry', [
            'cf-turnstile-response' => '',
        ])->assertSessionHasErrors('cf-turnstile-response');

        $this->assertFalse(session()->has('api_docs_until'));
    }

    public function test_the_gate_accepts_a_valid_token_and_sets_a_session(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'hostname' => request()->getHost(),
                'action' => 'api-documentation',
            ]),
        ]);

        $this->post('/api/documentation/entry', [
            'cf-turnstile-response' => 'valid-token',
        ])->assertSessionHas('api_docs_until');

        $this->get('/api/documentation')->assertOk();
    }
}
