# Verification commands

Run these before claiming a fix. Every result below came from this project on `takamatsu`.

## Formatting and tests

```sh
vendor/bin/pint --dirty --format agent
```

Local PHP is 8.3; Laravel needs ≥8.4.1. Recreate the PHP 8.5 test image once, then run the suite:

```sh
docker rm -f testphp >/dev/null 2>&1
docker run -d --name testphp dunglas/frankenphp:1-php8.5.12-bookworm sleep infinity >/dev/null
docker exec testphp install-php-extensions intl zip pdo_pgsql
docker commit testphp laravel-test-php:8.5 >/dev/null
docker rm -f testphp >/dev/null
```

```sh
docker run --rm --user 1000:1000 -v "$PWD:/app" -w /app \
  -e APP_ENV=testing laravel-test-php:8.5 \
  php artisan test --compact \
  tests/Feature/Web/TurnstileLoginTest.php \
  tests/Feature/Web/WebAuthTest.php \
  tests/Feature/Web/WebRegisterTest.php \
  tests/Feature/DatabaseErrorLoggingTest.php
```

Expected: `43 passed (170 assertions)`. Full suite: `676 passed, 14 skipped, 3 failed`; the three failures are pre-existing `LogBrowserTest` log-fixture cases, also failing on clean `HEAD`.

## URL scheme

```sh
docker run --rm --user 1000:1000 -v "$PWD:/app" -w /app \
  -e APP_ENV=production -e APP_URL=http://wrong.example \
  dunglas/frankenphp:1-php8.5.12-bookworm \
  php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo route("login"), PHP_EOL;'
```

Expected: `https://wrong.example/login` with scheme forced; `http://wrong.example/login` in `testing`.

## Deployed service

```sh
docker service ps testturnstyle-febe-wrepsl
docker service inspect testturnstyle-febe-wrepsl \
  --format '{{range .Spec.TaskTemplate.ContainerSpec.Env}}{{println .}}{{end}}' \
  | grep -E '^(APP_URL|DB_HOST|DB_DATABASE|TURNSTILE_SITE_KEY)='
```

Expected: `APP_URL=https://crud.w0pal.my.id`, `DB_HOST=testturnstyle-db-spameu`, `DB_DATABASE=turnstyledb`.

## HTTP checks

```sh
curl -sSL -o /dev/null -w '%{http_code}\n' https://crud.w0pal.my.id/login
curl -s -o /dev/null -w '%{http_code}\n' \
  -H 'Host: crud.w0pal.my.id' http://192.168.0.240:8088/login
curl -sS -D - --max-time 20 https://crud.w0pal.my.id/dashboard | grep -i location
```

Expected: `200`, `200`, and `Location: https://crud.w0pal.my.id/login` after the scheme fix. A bare `curl http://192.168.0.240:8088/login` returning `404` is expected.

## Key generation

```sh
php -r 'echo "base64:".base64_encode(random_bytes(32)), PHP_EOL;'
```

Use the output as `APP_KEY`. Never run plain `key:generate` for a deployed service — it writes local `.env`.

## Database network

```sh
docker run --rm --network dokploy-network alpine:3 \
  sh -c 'getent hosts testturnstyle-db-spameu'
```

Expected: an address for `testturnstyle-db-spameu`.

## Logs

```sh
f=$(find ~/containers/dokploy/logs/testturnstyle-febe-wrepsl \
      -name '*.log' -printf '%T@ %p\n' | sort -rn | head -1 | cut -d' ' -f2-)
tail -f "$f"
```

`ls -t` is wrapped in this shell and fails with an `--time` error; use `find`.
