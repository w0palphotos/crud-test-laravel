# Auth and URL debugging

## Turnstile on the login route

Turnstile guards `POST /login` only. `/register` is admin-only; `/api/auth/token` stays programmatic and keeps `throttle:6,1`. There is **no** app-level throttle on `POST /login`.

| File | Responsibility |
| --- | --- |
| `config/services.php` | `services.turnstile` keys and `verify_url` |
| `app/Http/Requests/LoginRequest.php` | `after()` calls `siteverify` and checks `success`, `hostname`, timeouts, and connection failure |
| `resources/views/auth/login.blade.php` | Widget and Cloudflare script render only when both keys exist |
| `lang/id/validation.php` | `validation.turnstile` error message |
| `tests/Feature/Web/TurnstileLoginTest.php` | Server-side contract |

Rules that matter when debugging:

- A site key without a secret renders nothing and verifies nothing. No half-protection.
- The token is posted as `cf-turnstile-response`; Cloudflare's widget creates the hidden input.
- Server rejects a missing token, `success:false`, hostname mismatch, or a siteverify connection failure. All produce the same Indonesian message.
- Bad credentials short-circuit before any Cloudflare call.
- Cloudflare's dummy keys return `hostname: example.com`, so they fail this app's hostname check on a real domain. Use real widget keys with `crud.w0pal.my.id` allowed.

### API documentation gate

`/api/documentation` (Swagger UI) and `/docs` (the JSON spec) redirect to `/api/documentation/entry` until a fresh Turnstile token is verified. The gate uses the same `api-documentation` action, checks the hostname, and stores a 30-minute `api_docs_until` session marker. The gate itself is a web route so it has CSRF/session; the protected L5-Swagger routes use `web` + `turnstile.docs`.

This gates the documentation and spec, not the API endpoints. The API still uses Sanctum bearer tokens. `/api/auth/token` remains a separate credential-based route and is not covered by this widget.

## Mixed content and generated URLs

Symptom: page loaded over HTTPS, but XHR goes to `http://crud.w0pal.my.id/account` and the browser blocks it.

Cause: `HandleInertiaRequests` shares absolute URLs built with `route()`, and Laravel's `UrlGenerator::formatScheme()` uses the **request scheme**, not `APP_URL`. Cloudflare Tunnel and Traefik reach FrankenPHP over plain HTTP, so Laravel can generate `http://` URLs even though `APP_URL=https://crud.w0pal.my.id`.

Fix already in the code: `AppServiceProvider::boot()` calls `URL::forceScheme('https')` when `$this->app->environment('production')`. Tests run as `testing`, so they stay on HTTP.

Prove it without deploying:

```sh
docker run --rm --user 1000:1000 -v "$PWD:/app" -w /app \
  -e APP_ENV=production -e APP_URL=http://wrong.example \
  dunglas/frankenphp:1-php8.5.12-bookworm \
  php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo route("login"), PHP_EOL;'
```

Expected: `https://wrong.example/login`. With `APP_ENV=testing`, expect `http://wrong.example/login`.

After deploying a change like this, hard-reload or clear site data: Inertia responses carry an ETag and are cached privately for 60 seconds.

## Administrator account

Production seeds products only. There is no admin and no `test@example.com` seed user. Create one from a shell in the app container:

```sh
cid=$(docker ps -q -f name=testturnstyle-febe-wrepsl.1 | head -1)
docker exec -it "$cid" php artisan admin:ensure
```

The command asks for email, display name, and password twice under a hidden prompt. Password policy: ≥12 characters, letters and numbers, not on the breached list. Options: `--email=`, `--name=`, `--reset`, `--force`. Re-running without `--reset` changes nothing. No `ADMIN_PASSWORD` variable and no password argument exist by design.

Count accounts without printing credentials:

```sh
docker exec "$cid" php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo "users=".App\Models\User::count()." admins=".App\Models\User::where("is_admin", true)->count().PHP_EOL;'
```

The administrator signs in at `/login` and creates ordinary accounts through admin-only `/register`.
