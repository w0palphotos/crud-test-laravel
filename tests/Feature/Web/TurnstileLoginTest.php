<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Turnstile guards the one write route a guest can reach. The register form is
 * behind the admin middleware, and the API issues tokens only to accounts that
 * already exist, so neither needs a challenge.
 *
 * The test request host is 127.0.0.1, which is what siteverify must echo for a
 * token to count: a token issued for another hostname is worthless here.
 */
class TurnstileLoginTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function enableTurnstile(): array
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

    public function test_the_login_page_renders_no_widget_without_keys(): void
    {
        Http::preventStrayRequests();

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('cf-turnstile', false)
            ->assertDontSee('turnstile/v0/api.js');
    }

    public function test_the_login_page_renders_the_widget_with_a_site_key(): void
    {
        $this->enableTurnstile();

        $this->get('/login')
            ->assertOk()
            ->assertSee('data-sitekey="1x00000000000000000000AA"', false)
            ->assertSee('turnstile/v0/api.js');
    }

    public function test_a_verified_token_signs_the_user_in(): void
    {
        $credentials = $this->enableTurnstile();
        $user = $this->userWithThatPassword();

        Http::preventStrayRequests();
        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'hostname' => '127.0.0.1',
            ]),
        ]);

        $this->post('/login', [...$credentials, 'cf-turnstile-response' => 'valid-token'])
            ->assertRedirect(route('account.show'));

        $this->assertAuthenticatedAs($user);
        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
                && $data['secret'] === 'test-secret'
                && $data['response'] === 'valid-token'
                && $data['remoteip'] === '127.0.0.1';
        });
    }

    public function test_a_missing_token_is_rejected_without_calling_cloudflare(): void
    {
        $credentials = $this->enableTurnstile();
        $this->userWithThatPassword();

        Http::preventStrayRequests();

        $this->from('/login')->post('/login', $credentials)
            ->assertRedirect('/login')
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
    }

    public function test_a_failed_challenge_is_rejected(): void
    {
        $credentials = $this->enableTurnstile();
        $this->userWithThatPassword();

        Http::preventStrayRequests();
        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'hostname' => '127.0.0.1',
                'error-codes' => ['invalid-input-response'],
            ]),
        ]);

        $this->from('/login')->post('/login', [...$credentials, 'cf-turnstile-response' => 'bad-token'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
    }

    public function test_a_token_from_another_hostname_is_rejected(): void
    {
        $credentials = $this->enableTurnstile();
        $this->userWithThatPassword();

        Http::preventStrayRequests();
        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'hostname' => 'attacker.example',
            ]),
        ]);

        $this->from('/login')->post('/login', [...$credentials, 'cf-turnstile-response' => 'stolen-token'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
    }

    public function test_an_unreachable_verification_service_rejects_the_login(): void
    {
        $credentials = $this->enableTurnstile();
        $this->userWithThatPassword();

        Http::preventStrayRequests();
        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::failedConnection(),
        ]);

        $this->from('/login')->post('/login', [...$credentials, 'cf-turnstile-response' => 'valid-token'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
    }

    public function test_bad_credentials_do_not_call_cloudflare(): void
    {
        $this->enableTurnstile();

        Http::preventStrayRequests();

        $this->post('/login', [
            'email' => '',
            'password' => '',
        ])->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_a_site_key_without_a_secret_does_not_half_protect_the_form(): void
    {
        config()->set('services.turnstile.site_key', '1x00000000000000000000AA');
        config()->set('services.turnstile.secret_key', null);

        $user = $this->userWithThatPassword();

        Http::preventStrayRequests();

        $this->get('/login')->assertDontSee('cf-turnstile', false);

        $this->post('/login', [
            'email' => 'ada@example.com',
            'password' => 'correct-horse-battery9',
        ])->assertRedirect(route('account.show'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_still_works_without_turnstile_keys(): void
    {
        $user = $this->userWithThatPassword();

        Http::preventStrayRequests();

        $this->post('/login', [
            'email' => 'ada@example.com',
            'password' => 'correct-horse-battery9',
        ])->assertRedirect(route('account.show'));

        $this->assertAuthenticatedAs($user);
    }
}
