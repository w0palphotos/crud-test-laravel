# Error notifications and storage debugging

## Where errors go now

Slack is no longer called. `bootstrap/app.php` used to register `SlackErrorNotifier` as an exception reporter; that hook and the service are gone. Errors now follow Laravel's normal logging path:

```text
Throwable → logging.default = stack → stderr + database
                                      → DatabaseLogHandler → system_error_logs
```

The image defaults to `LOG_CHANNEL=stack` and `LOG_STACK=stderr,database`. `config/logging.php` always appends `database` to the stack. `DatabaseLogHandler` writes through the app's DB connection, so it works even when the container filesystem is read-only or recycled. Its own failures are swallowed — logging must never crash the request.

Read the rows at `/admin/logs` (admin-only) or with a read-only query:

```sh
cid=$(docker ps -q -f name=testturnstyle-febe-wrepsl.1 | head -1)
docker exec "$cid" php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach (App\Models\SystemErrorLog::latest()->limit(10)->get(["environment","message","created_at"]) as $row) { echo $row->created_at." ".$row->environment." ".$row->message.PHP_EOL; }'
```

`LOG_SLACK_WEBHOOK_URL` is now unused. The `slack` channel definition can stay harmlessly in `config/logging.php`; nothing calls it.

## The reported upload error

```text
[testing] Laravel - Fatal ErrorException:
RuntimeException
Request: POST http://127.0.0.1:8000/admin/uploads
Message: Bucket tidak ada di project ini. Periksa AWS_BUCKET dan ref project di AWS_ENDPOINT.
Location: /app/app/Actions/StoreUploadedImage.php:148
```

| Step | Reading |
| --- | --- |
| Evidence | `NoSuchBucket` came back from the S3 client; `StoreUploadedImage::explain()` translated it into that Indonesian sentence |
| Finding | This is a **storage** configuration error, not a database error. Moving the database to Dokploy does not change `IMAGES_DISK` or `AWS_*` |
| Path | Check the resolved disk config, then either fix the S3 bucket or switch the image disk to local |

## Check resolved config

Local PHP is 8.3 and cannot boot this project, so run Artisan in a PHP 8.5 container. From the repo root:

```sh
docker run --rm --user 1000:1000 -v "$PWD:/app" -w /app \
  dunglas/frankenphp:1-php8.5.12-bookworm \
  sh -c 'php artisan config:show images.disk; php artisan config:show filesystems.disks.s3.bucket; php artisan config:show filesystems.disks.s3.endpoint'
```

For the deployed process:

```sh
cid=$(docker ps -q -f name=testturnstyle-febe-wrepsl.1 | head -1)
docker exec "$cid" sh -c 'php artisan config:show images.disk; php artisan config:show filesystems.disks.s3.bucket; php artisan config:show filesystems.disks.s3.endpoint'
```

Observed on 2026-12-09 in both places: `images.disk = public`, S3 bucket empty, endpoint `null`. A `NoSuchBucket` notification is therefore historical or from another environment — check its timestamp and `APP_ENV` before changing config. The values that matter are the ones the **process** resolved, not the values visible in a dashboard.

## Stop using AWS

Two coherent options:

| Option | Setup | Cost |
| --- | --- | --- |
| Keep S3 | Create the bucket in Storage, set `AWS_BUCKET`, `AWS_ENDPOINT`, `AWS_DEFAULT_REGION`, keys, and `AWS_URL`. Bucket must be public for browser reads and allow `image/*` | Durable; external dependency remains |
| No S3 | `IMAGES_DISK=public`, run `php artisan storage:link`, mount a persistent volume at `/app/storage/app/public` in Dokploy | No AWS; requires a volume or uploads vanish on recycle |

For local work, `IMAGES_DISK=public` is the default and needs no credentials. The web and API upload tests fake the disk (`Storage::fake`) and set `config('images.disk')` to the faked name, so they should never reach S3. If a test does reach S3, an env value is leaking into `testing`.

## Verification

```sh
vendor/bin/pint --dirty --format agent
docker run --rm --user 1000:1000 -v "$PWD:/app" -w /app \
  -e APP_ENV=testing laravel-test-php:8.5 \
  php artisan test --compact tests/Feature/DatabaseErrorLoggingTest.php
```

Expected: `1 passed`. The test logs an error and asserts a row in `system_error_logs`.

After deploying, trigger a harmless known failure and confirm a new row appears at `/admin/logs`. Do not paste webhook URLs, keys, or tokens into chat.
