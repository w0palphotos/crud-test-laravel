<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regression tests for the obvious ways a login request could try to get past
 * Turnstile without a valid Cloudflare token. These are negative tests: they
 * assert that the bypass attempts are rejected, not that a bypass exists.
 *
 * The happy path and the real browser widget belong in the Playwright suite.
 */
class TurnstileBypassTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function turnstileEnabled(): array
    {
        config()->set('services.turnstile.site_key', '1x00000000000000000000AA');
        config()->set('services.turnstile.secret_key', 'test-secret');

        return [
            'email' => 'ada@example.com',
            'password' => 'correct-horse-battery9',
        ];
    }

    private function userWithThatPassword(): User
    {
        return User::factory()->create([
            'email' => 'ada@example.com',
            'password' => 'correct-horse-battery9',
        ]);
    }

    public function test_a_forged_token_is_rejected_by_cloudflare(): void
    {
        $credentials = $this->turnstileEnabled();
        $this->userWithThatPassword();

        Http::preventStrayRequests();
        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'hostname' => '127.0.0.1',
                'error-codes' => ['invalid-input-response'],
            ]),
        ]);

        $this->from('/login')->post('/login', [
            ...$credentials,
            'cf-turnstile-response' => 'not-a-real-token',
        ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
    }

    public function test_an_empty_token_is_rejected_without_calling_cloudflare(): void
    {
        $credentials = $this->turnstileEnabled();
        $this->userWithThatPassword();

        Http::preventStrayRequests();

        $this->from('/login')->post('/login', [
            ...$credentials,
            'cf-turnstile-response' => '',
        ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_a_success_response_without_a_hostname_is_rejected(): void
    {
        $credentials = $this->turnstileEnabled();
        $this->userWithThatPassword();

        Http::preventStrayRequests();
        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
            ]),
        ]);

        $this->from('/login')->post('/login', [
            ...$credentials,
            'cf-turnstile-response' => 'token-without-hostname',
        ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
    }

    public function test_a_string_true_success_flag_is_rejected(): void
    {
        $credentials = $this->turnstileEnabled();
        $this->userWithThatPassword();

        Http::preventStrayRequests();
        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => 'true',
                'hostname' => '127.0.0.1',
            ]),
        ]);

        $this->from('/login')->post('/login', [
            ...$credentials,
            'cf-turnstile-response' => 'string-true-token',
        ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
    }

    public function test_an_empty_secret_does_not_half_protect_the_form(): void
    {
        config()->set('services.turnstile.site_key', '1x00000000000000000000AA');
        config()->set('services.turnstile.secret_key', '');

        $user = $this->userWithThatPassword();

        Http::preventStrayRequests();

        $this->get('/login')->assertDontSee('cf-turnstile', false);

        $this->post('/login', [
            'email' => 'ada@example.com',
            'password' => 'correct-horse-battery9',
        ])
            ->assertRedirect(route('account.show'));

        $this->assertAuthenticatedAs($user);
    }
}
