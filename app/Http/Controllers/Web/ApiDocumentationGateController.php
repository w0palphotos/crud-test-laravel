<?php

namespace App\Http\Controllers\Web;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class ApiDocumentationGateController
{
    public function show(): View
    {
        return view('api.documentation-gate');
    }

    public function verify(Request $request): RedirectResponse
    {
        $siteKey = config('services.turnstile.site_key');
        $secret = config('services.turnstile.secret_key');

        if (! is_string($siteKey) || $siteKey === '' || ! is_string($secret) || $secret === '') {
            return back()->withErrors([
                'cf-turnstile-response' => 'Dokumentasi API belum dikonfigurasi dengan benar.',
            ]);
        }

        $token = $request->input('cf-turnstile-response');

        if (! is_string($token) || $token === '') {
            return back()->withErrors(['cf-turnstile-response' => __('validation.turnstile')]);
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(3)
                ->timeout(5)
                ->post(config('services.turnstile.verify_url'), [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $request->ip(),
                    'action' => 'api-documentation',
                ]);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return back()->withErrors(['cf-turnstile-response' => __('validation.turnstile')]);
        }

        $valid = $response->successful()
            && $response->json('success') === true
            && $response->json('action') === 'api-documentation'
            && hash_equals($request->getHost(), (string) $response->json('hostname'));

        if (! $valid) {
            return back()->withErrors(['cf-turnstile-response' => __('validation.turnstile')]);
        }

        session()->put('api_docs_until', now()->addMinutes(30)->getTimestamp());

        return redirect()->route('l5-swagger.default.api');
    }
}
