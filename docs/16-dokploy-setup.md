# Dokploy setup and Turnstile rollout

Runbook for the working deployment on host `takamatsu` (`192.168.0.240`), recorded 2026-12-09. It is both the history of what we changed and the checklist for repeating it.

> **Secrets:** nothing in this file is a real credential. `APP_KEY`, `TURNSTILE_SECRET_KEY`, `DB_PASSWORD`, and the GitHub PAT are set in Dokploy's UI only. Never commit them.
>
> **Rollback:** restoring a deployment also restores its environment variables. After a rollback test, re-apply the env below and redeploy.
>
> **Host access:** `http://192.168.0.240:8088/login` returns `404 page not found` by design. Traefik routes on `Host`; use `https://crud.w0pal.my.id/login` or `curl -H 'Host: crud.w0pal.my.id' ...`.
>
> **Port 3000** on this host is the Dokploy panel. Do not point the Cloudflare tunnel at it.

## What runs today

| Piece | Value |
| --- | --- |
| GitHub repo / branch | `w0palphotos/crud-test-laravel`, `main` |
| Commits that made it work | `fcc48fa` (Docker), `6389d86` (Turnstile) |
| Dokploy app service | `testturnstyle-febe-wrepsl` |
| Build | `Dockerfile.vercel`, context `.`, stage `staging` (empty also works) |
| Container port | `80` (FrankenPHP image default `PORT=80`) |
| Postgres service | `testturnstyle-db-spameu`, database `turnstyledb`, user `user`, port `5432` |
| Public hostname | `crud.w0pal.my.id` |
| Cloudflare tunnel service URL | `http://192.168.0.240:8088` (Traefik HTTP) |
| Dokploy domain HTTPS | Off — Cloudflare terminates TLS |
| Auth protection | Turnstile on `POST /login` only; token verified server-side with hostname check |

## Re-setup checklist

### 1. Code

Turnstile lives on the one public write route. `/register` is behind the admin middleware and `/api/auth/token` is programmatic, so neither gets a challenge.

- `config/services.php` — `services.turnstile`: `site_key`, `secret_key`, `verify_url`.
- `app/Http/Requests/LoginRequest.php` — `after()` posts `cf-turnstile-response` to `siteverify` with `connectTimeout(3)`, `timeout(5)`, `remoteip`, then requires `success === true` and `hostname === $request->getHost()`. Missing token, bad response, mismatch, and `ConnectionException` all add a validation error. It returns early when email/password already failed, so malformed requests never call Cloudflare.
- `resources/views/auth/login.blade.php` — widget and script render only when **both** keys are set. A half-configured widget is never shown; the page still works without JavaScript when Turnstile is off.
- `lang/id/validation.php` — `validation.turnstile` message.
- `.env.example`, `env.vercel.example` — key placeholders.
- `tests/Feature/Web/TurnstileLoginTest.php` — 10 tests: widget on/off, verified login, rejected token, missing token, hostname mismatch, failed challenge, unreachable siteverify, no call on bad credentials, half config, no keys.

Verification commands and real results:

```sh
vendor/bin/pint --dirty --format agent
docker run --rm --user 1000:1000 \
  -v "$PWD:/app" -w /app -e APP_ENV=testing \
  laravel-test-php:8.5 php artisan test --compact \
  tests/Feature/Web/TurnstileLoginTest.php \
  tests/Feature/Web/WebAuthTest.php \
  tests/Feature/Web/WebRegisterTest.php \
  tests/Feature/DatabaseErrorLoggingTest.php
```

Result: `43 passed (170 assertions)`. Full suite: `676 passed, 14 skipped, 3 failed`; the three failures are pre-existing `LogBrowserTest` log-fixture cases, also failing on clean `HEAD`.

### 2. Build image

`Dockerfile.vercel` has two usable targets:

```text
FROM ... AS base
FROM ... AS assets
FROM base AS dependencies
FROM base AS staging
FROM staging AS runtime
```

`docker/entrypoint.sh` runs `php artisan migrate --force` only when `RUN_MIGRATIONS=true`, then `exec "$@"`. Vercel leaves that variable unset; Dokploy sets it to `true` with one replica so concurrent cold starts cannot race over migrations.

```sh
docker build --target staging -f Dockerfile.vercel -t crud-test-laravel:dokploy-verify .
docker build --target runtime -f Dockerfile.vercel -t crud-test-laravel:runtime-verify .
```

Both builds completed from a fresh clone of pushed `main`.

### 3. Dokploy app

| Setting | Value |
| --- | --- |
| Provider | GitHub, `w0palphotos/crud-test-laravel`, branch `main`, Build Path `/`, Trigger `On Push` |
| Build Type | Dockerfile |
| Docker File | `Dockerfile.vercel` |
| Docker Context Path | `.` |
| Docker Build Stage | `staging` — or leave empty to build the final `runtime` stage |
| Domain | `crud.w0pal.my.id`, Path `/`, Internal Path `/`, Strip Path off, Container Port `80`, HTTPS off |
| Cluster | one replica |

Build Stage takes a Dockerfile stage name, not an environment name. `test` and `production` are both invalid here. Pushing the code is a prerequisite: an old clone has only the `runtime` stage.

### 4. Local Postgres

In the same Dokploy project: **Add Database → PostgreSQL**.

| Field | Value |
| --- | --- |
| Display / App Name | `testturnstyle-db-spameu` |
| Database Name | `turnstyledb` |
| User | `user` |
| Password | set in Dokploy; copy the same value into the app's `DB_PASSWORD` |
| Internal Port | `5432` |

`DB_HOST` is the **Internal Host** shown in the database service's General tab, not the display name typed when creating it. App and DB share the `dokploy-network` overlay; DNS resolves there:

```sh
docker run --rm --network dokploy-network alpine:3 \
  sh -c 'getent hosts testturnstyle-db-spameu'
```

Do not reuse `dokploy-postgres`: that instance stores Dokploy's own metadata.

### 5. Environment

Set on the app service in Dokploy. Placeholders stay placeholders in git.

```dotenv
APP_ENV=production
APP_DEBUG=false
LOG_CHANNEL=stack
LOG_STACK=stderr,database
APP_KEY=base64:<generated-once>
APP_URL=https://crud.w0pal.my.id

DB_CONNECTION=pgsql
DB_HOST=testturnstyle-db-spameu
DB_PORT=5432
DB_DATABASE=turnstyledb
DB_USERNAME=user
DB_PASSWORD=<from-database-service>
DB_URL=

SESSION_DRIVER=database
CACHE_STORE=database
RUN_MIGRATIONS=true

TURNSTILE_SITE_KEY=<public-site-key>
TURNSTILE_SECRET_KEY=<private-secret-key>
```

`DB_URL=` must be explicitly empty. A stale Supabase URL overrides every discrete `DB_*` value.

Generate `APP_KEY` without booting Laravel (the local shell has PHP 8.3, the project needs ≥8.4.1):

```sh
php -r 'echo "base64:".base64_encode(random_bytes(32)), PHP_EOL;'
```

Reuse an existing key if old sessions must survive; regenerating it invalidates cookies.

For Turnstile, create a widget at dash.cloudflare.com → Turnstile → Add Widget, allow hostname `crud.w0pal.my.id`, then copy the site key and secret into Dokploy. Cloudflare's dummy keys return `hostname: example.com`, so they fail this app's hostname check — use real widget keys.

### 6. Domain and tunnel

Cloudflare Zero Trust → Tunnels → the `takamatsu` tunnel → Public Hostname:

```text
Subdomain: crud
Domain:     w0pal.my.id
Service:    HTTP
URL:        http://192.168.0.240:8088
```

Traefik on `8088` is HTTP; `8448` is HTTPS. Dokploy's generated rule for this app routes `Host("crud.w0pal.my.id")` to `http://testturnstyle-febe-wrepsl:80`. The generated file is at `~/containers/dokploy/traefik/dynamic/testturnstyle-febe-wrepsl.yml`.

Reusing `crud.w0pal.my.id` takes it over from the older `cruddokploy-test-ej9j6d` app. That was intentional here.

### 7. Verification

```sh
docker service ps testturnstyle-febe-wrepsl
docker service inspect testturnstyle-febe-wrepsl \
  --format '{{range .Spec.TaskTemplate.ContainerSpec.Env}}{{println .}}{{end}}' \
  | grep '^DB_HOST='
curl -sSL -o /dev/null -w '%{http_code}\n' https://crud.w0pal.my.id/login
curl -s -o /dev/null -w '%{http_code}\n' \
  -H 'Host: crud.w0pal.my.id' http://192.168.0.240:8088/login
```

Real results after the successful deploy:

| Command | Result |
| --- | --- |
| `docker service inspect ... \| grep '^DB_HOST='` | `DB_HOST=testturnstyle-db-spameu` |
| `curl -sSL https://crud.w0pal.my.id/login` | `200`, form action `https://crud.w0pal.my.id/login`, widget `data-sitekey="0x4AAAAAAGnBwryhmNT1N7oE"` |
| `curl -H 'Host: crud.w0pal.my.id' http://192.168.0.240:8088/login` | `200` HTML |
| `curl http://192.168.0.240:8088/login` | `404 page not found` — expected, no Host router |

Full build and push logs are on the host:

```sh
f=$(find ~/containers/dokploy/logs/testturnstyle-febe-wrepsl \
      -name '*.log' -printf '%T@ %p\n' | sort -rn | head -1 | cut -d' ' -f2-)
tail -f "$f"
```

`ls -t` is wrapped in this shell (`-t` is parsed as `--time`), so use `find` as above. `docker service logs` shows runtime logs only, not build or registry push output.

### 8. Administrator account

Production seeds products only — no user, no admin. The seeded `test@example.com` / `password` account exists only outside production and is deliberately absent here. Create the administrator from a shell inside the app container:

```sh
cid=$(docker ps -q -f name=testturnstyle-febe-wrepsl.1 | head -1)
docker exec -it "$cid" php artisan admin:ensure
```

The command asks for email, display name, and the password twice under a hidden prompt. Password policy: at least 12 characters, letters and numbers, not on the breached-password list. To skip the first two prompts:

```sh
docker exec -it "$cid" php artisan admin:ensure \
  --email=admin@example.com --name=Admin
```

`--reset` replaces an existing admin password and revokes its tokens; `--force` skips confirmation. Re-running without `--reset` changes nothing. There is no `ADMIN_PASSWORD` variable and no password argument — both would leak into shell history or process lists.

Check state without printing credentials:

```sh
docker exec "$cid" php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo "users=".App\Models\User::count()." admins=".App\Models\User::where("is_admin", true)->count().PHP_EOL;'
```

The administrator then signs in at `/login` and creates ordinary accounts through `/register`, which is admin-only.

### 9. Auto deploy

The "On Push" setting alone does not deploy. This repo uses `.github/workflows/deploy.yml`: a push to `main` POSTs the Dokploy webhook URL with `x-github-event: push`, waits for `https://crud.w0pal.my.id/api/documentation` to return `302`, and updates a **Dokploy** check. Add repository secret `DOKPLOY_WEBHOOK_URL` (from Dokploy → Deployments) and `APP_URL=https://crud.w0pal.my.id`. Point the Dokploy GitHub App webhook at `/api/health` so it does not deploy twice. Full details in [50. Auto deploy on push](debugging/50-auto-deploy.md).

### 10. Demo chart data

`DemoChartSeeder` adds a deterministic 12-month ledger (36 delivered sales, 8 products, 6 customers, 3 salespeople) with rising revenue from about 375jt to 705jt. It uses no Faker, so it runs in the production image, and it matches rows by natural key, so re-running adds nothing.

Once the seeder is in the deployed image:

```sh
cid=$(docker ps -q -f name=testturnstyle-febe-wrepsl.1 | head -1)
docker exec "$cid" php artisan db:seed --class=DemoChartSeeder --force --no-interaction
```

Verified result: `sales=36 items=36 products=8 customers=6`, 12 monthly points, first `375000000.00`, last `705000000.00`. Do not use `SalesDeskSeeder` for this — it deletes and replaces the catalogue and ledger, and needs Faker which is absent from the production image.

## Rollback and GHCR registry

Dokploy has two rollback modes:

- **Local** — images stay on the host. No registry config needed. This is enough for one Dokploy host and works with the GitHub + Dockerfile build above.
- **Registry-based** — every deploy pushes a tagged image and each deployment links to it. Needed only for a separate build server, multiple deploy hosts, or offsite retention.

The registry config that was tested:

```text
Registry Name:  crud-ghcr
Username:       w0palphotos          # GitHub account, not ghcr.io
Password:       <classic PAT with write:packages, read:packages; repo if private>
Image Prefix:   w0palphotos          # not the full ghcr.io/owner/repo path
Registry URL:   ghcr.io              # not registry.example.com
Server:         left unset
```

Dokploy tags pushed images as `<registryUrl>/<imagePrefix||username>/<app-name>`, here `ghcr.io/w0palphotos/testturnstyle-febe-wrepsl:v1`. A full path in Image Prefix would produce an invalid nested tag.

Two failure modes were seen:

1. `Get "https://ghcr.io/v2/": denied: denied` at login — wrong token type or missing scopes. GitHub Packages accepts **classic** PATs for registry auth, not fine-grained tokens.
2. `Login Succeeded`, many layers `Pushed`, then `error from registry: denied` — authenticated but no write scope. A `read:packages`-only token can log in yet cannot push the manifest. Regenerate with `write:packages`.

While the registry push failed, every deployment aborted before applying env changes, so the running service kept the old broken `DB_HOST`. To break that deadlock, disable registry-based rollback in **Deployments → Rollback Settings**, deploy successfully, then fix the PAT and re-enable. Creating the registry alone does not enable registry rollback; it must be selected there.

Rollback restores the whole deployment record including env. After any rollback test, re-apply the env block above and redeploy.

## Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| `target stage "test" could not be found` | Build Stage set to an environment name | Use `staging` or leave empty; push code first |
| `target stage "production" could not be found` | Same mistake, different word | Stage names are only `FROM ... AS <name>` |
| `404 page not found` at `http://192.168.0.240:8088/login` | Traefik matches `Host`; bare IP has no router | Open `https://crud.w0pal.my.id/login` |
| `Bad Gateway` with correct Host header | App service down or restarting | `docker service ps` and `docker service logs` |
| `could not translate host name "turnstyledb"` | `DB_HOST` was the display name, not Internal Host | Set `testturnstyle-db-spameu` |
| Mixed Content: XHR to `http://crud.w0pal.my.id/account` on an HTTPS page | Laravel took the scheme from the plain-HTTP origin request, not `APP_URL` | `URL::forceScheme('https')` in `AppServiceProvider::boot()` under production; hard-reload after deploy |
| Login page rendered but DB migration failed | `DB_DATABASE` was `crud`, database is `turnstyledb` | Use the value from the DB service's General tab |
| GHCR `denied: denied` at login | Fine-grained PAT or missing scopes | Classic PAT with `write:packages` |
| GHCR `denied` after layers pushed | Token has read scope only | Add `write:packages`, update registry Password |
| Env correct in UI, old in `docker service inspect` | Last deployment failed, so env was never applied | Fix deploy, then redeploy |
| `Composer detected issues in your platform ... PHP 8.3.37` | Local PHP older than project requirement | Use `php -r` key generation, or PHP 8.5 container |
| Turnstile test keys fail on the real domain | Test secret returns `hostname: example.com` | Use real widget keys with the domain allowed |

## Known tradeoffs

- The login page normally avoids JavaScript; with Turnstile enabled it loads Cloudflare's small script. When keys are absent the page is plain HTML again.
- Turnstile is on the web login form only. The API token route keeps its existing throttle so API clients are unaffected.
- Sessions and cache use the local Postgres database. `QUEUE_CONNECTION=sync` inside the image, so no queue worker is needed.
- Reusing `crud.w0pal.my.id` displaced the previous app's route in Traefik. Use another subdomain if both apps must coexist.
