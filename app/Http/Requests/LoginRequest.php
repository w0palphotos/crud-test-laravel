<?php

namespace App\Http\Requests;

use App\Rules\AccountValidation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Validator;

class LoginRequest extends FormRequest
{
    /**
     * Canonicalise the email, so signing in is case-insensitive in exactly the
     * way registration and the unique index are.
     *
     * Without this, an account stored as "ada@example.com" could not be reached by
     * typing the address as it was first entered — the person would be told their
     * credentials were wrong for the specific crime of typing their own address
     * with a capital letter.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => AccountValidation::normaliseEmail($this->input('email')),
        ]);
    }

    /**
     * Credential shape only, never the creation policy.
     *
     * There is deliberately no strength rule here. This validates that an email
     * and a password were supplied so an account can be looked up; whether that
     * password was ever strong enough to set is settled when it is set. Applying
     * the creation policy at sign-in would lock out every account created under
     * an older policy, on the grounds that a password they cannot change is a
     * problem they are being asked to log in to report.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Turnstile, but only when both keys are set.
     *
     * This runs in after() rather than rules() so a request with a broken email
     * or password never spends a call to Cloudflare. ponytail: one public door
     * owns the check today; extract a Rule when a second public door needs it.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        $secret = config('services.turnstile.secret_key');

        if (! is_string($secret) || $secret === '' || ! config('services.turnstile.site_key')) {
            return [];
        }

        return [function (Validator $validator) use ($secret): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $token = $this->input('cf-turnstile-response');

            if (! is_string($token) || $token === '') {
                $validator->errors()->add('cf-turnstile-response', __('validation.turnstile'));

                return;
            }

            try {
                $response = Http::asForm()
                    ->connectTimeout(3)
                    ->timeout(5)
                    ->post(config('services.turnstile.verify_url'), [
                        'secret' => $secret,
                        'response' => $token,
                        'remoteip' => $this->ip(),
                    ]);
            } catch (ConnectionException) {
                $validator->errors()->add('cf-turnstile-response', __('validation.turnstile'));

                return;
            }

            $valid = $response->successful()
                && $response->json('success') === true
                && hash_equals($this->getHost(), (string) $response->json('hostname'));

            if (! $valid) {
                $validator->errors()->add('cf-turnstile-response', __('validation.turnstile'));
            }
        }];
    }
}
