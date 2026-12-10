# Turnstile PHPUnit coverage

The Turnstile server contract lives in `tests/Feature/Web/TurnstileLoginTest.php`. These are Laravel **feature tests** — they hit the `/login` route and use an in-memory database — but they do not use a browser or a real Cloudflare call.

Current result:

```text
Core Turnstile file: 10 passed (47 assertions)
Bypass regression file: 5 passed (27 assertions)
Combined Turnstile suite: 15 passed (74 assertions)
API documentation gate: 3 passed (10 assertions)
```

The bypass file is `tests/Feature/Web/TurnstileBypassTest.php`. It attempts obvious bypass paths and asserts they are rejected. It is a negative/security regression suite, not a working bypass.

## What is covered

| Scenario | Expected behaviour |
| --- | --- |
| No Turnstile keys | Login page renders without `cf-turnstile` or the Turnstile script |
| Site key present | Widget markup and `turnstile/v0/api.js` are rendered |
| Valid token | `POST /login` sends `secret`, `response`, and `remoteip` to Cloudflare, then signs the user in |
| Missing token | Rejected with a `cf-turnstile-response` error, and Cloudflare is not called |
| Cloudflare returns `success: false` | Login rejected with the validation error |
| Token hostname mismatch | Login rejected even when Cloudflare returns `success: true` |
| Cloudflare unreachable | Login rejected instead of allowing through |
| Bad email/password | Validation errors, no Cloudflare call |
| Site key without secret | Widget does not render and login still works — no half-protected form |
| No Turnstile keys | Login still works |

The happy-path test fakes Cloudflare’s `siteverify` response with `success: true` and `hostname: 127.0.0.1`. The test request host is `127.0.0.1`, so the app’s `hash_equals($request->getHost(), $response->json('hostname'))` check passes. That proves the app accepts a successful response and sends the right fields; it does not prove Cloudflare will issue a token for the real production hostname.

The missing-token test also proves the short circuit: the server rejects an empty token without spending a call to Cloudflare.

## Bypass regression tests

`tests/Feature/Web/TurnstileBypassTest.php` adds five negative tests:

| Attempt | Expected |
| --- | --- |
| Forged token such as `not-a-real-token` | Cloudflare returns failure; login rejected |
| Empty token | Rejected before any Cloudflare call; no HTTP request sent |
| `success: true` but no `hostname` | Rejected; hostname check cannot pass |
| `success: "true"` as a string | Rejected; the app requires a real boolean `true` |
| Empty secret with a site key | Widget does not render; login works — this documents the misconfiguration that disables protection |

Run both Turnstile files:

```sh
cd ~/storage/Projects/crud-test-laravel
docker run --rm --user 1000:1000 -v "$PWD:/app" -w /app \
  -e APP_ENV=testing dunglas/frankenphp:1-php8.5.12-bookworm \
  php artisan test --compact \
  tests/Feature/Web/TurnstileLoginTest.php \
  tests/Feature/Web/TurnstileBypassTest.php
```

Expected: `15 passed (74 assertions)`.

## Run it

```sh
cd ~/storage/Projects/crud-test-laravel
docker run --rm --user 1000:1000 -v "$PWD:/app" -w /app \
  -e APP_ENV=testing dunglas/frankenphp:1-php8.5.12-bookworm \
  php artisan test --compact \
  tests/Feature/Web/TurnstileLoginTest.php \
  tests/Feature/Web/TurnstileBypassTest.php
```

Expected: `15 passed (74 assertions)`.

Full-suite result after the documentation gate: `686 passed, 14 skipped, 2 failed (3430 assertions)`. The two failures are pre-existing `LogBrowserTest` log-fixture cases, also failing on clean `HEAD` according to the setup runbook.

## What it does not cover

- Real Cloudflare token issuance, expiry, or browser behaviour
- The widget rendering in an actual browser
- The production hostname path
- A real human solving the interactive checkbox

Those belong to the Playwright layer in [60-turnstile-e2e.md](60-turnstile-e2e.md). The PHPUnit tests are the fast regression check for the server rules; the Playwright test is the end-to-end browser check. Neither should be dropped in favour of the other.
