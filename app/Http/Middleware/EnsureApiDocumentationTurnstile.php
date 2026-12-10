<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires a fresh Turnstile gate before the Swagger UI or its spec is served.
 *
 * The gate sets a short-lived server-side session marker. This middleware is
 * deliberately stateless about the token itself: Cloudflare has already verified
 * it, and the marker only controls how long the browser may keep viewing the
 * documentation without solving another challenge.
 */
class EnsureApiDocumentationTurnstile
{
    public function handle(Request $request, Closure $next): Response
    {
        $until = (int) $request->session()->get('api_docs_until', 0);

        if ($until >= now()->getTimestamp()) {
            return $next($request);
        }

        return redirect()->route('api.documentation.entry');
    }
}
