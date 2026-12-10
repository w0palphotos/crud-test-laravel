# Debugging entry point

Start here when the deployed app, auth, or tests misbehave. Every claim below was observed on host `takamatsu`; this is a map of this system, not generic Laravel advice.

## System map

| Layer | Address | Role |
| --- | --- | --- |
| Browser | `https://crud.w0pal.my.id` | Public origin; HTTPS terminates at Cloudflare |
| Cloudflare Tunnel | public hostname → `http://192.168.0.240:8088` | Encrypted QUIC tunnel, plain HTTP to the host |
| Traefik | `192.168.0.240:8088` HTTP, `8448` HTTPS | Routes by `Host` header to the app service |
| App service | `testturnstyle-febe-wrepsl`, container port `80` | FrankenPHP, Laravel 13 |
| Database service | `testturnstyle-db-spameu:5432`, database `turnstyledb` | Local PostgreSQL, same overlay network |
| Dokploy panel | `192.168.0.240:3000` | Never expose this through the tunnel |

## Rules before changing code

1. Reproduce with a command and keep the exact output. UI text alone is not evidence.
2. Check the **running** service, not the Dokploy form: `docker service ps` and `docker service inspect`.
3. Environment edits take effect only when a deployment succeeds. A failed build or registry push leaves the old env running.
4. A rollback restores the whole deployment record, including env values.
5. Never paste secrets into chat or commit them. Use `<placeholder>` in docs.
6. Local PHP is 8.3 and cannot boot this PHP ≥8.4 project. Run Artisan in a PHP 8.5 container.

## Evidence chain

| Step | Question | Example |
| --- | --- | --- |
| Evidence | What did the command actually return? | `curl ... /dashboard` → `Location: http://crud.w0pal.my.id/login` |
| Finding | What does that prove? | Laravel generated the URL with the request scheme, not `APP_URL` |
| Path | What changes the outcome? | `URL::forceScheme('https')` in production boot |

## Debugging pages

| Page | Use when |
| --- | --- |
| [10. Deployment and registry](10-deployment-and-registry.md) | Build fails, 404/502, DB host errors, GHCR push denied, rollback surprises |
| [20. Auth and URLs](20-auth-and-urls.md) | Turnstile, mixed content, login/admin questions, route URL scheme |
| [30. Verification commands](30-verification-commands.md) | You need the exact commands and expected results |
| [40. Error notifications and storage](40-error-notifications-and-storage.md) | Slack removal, database error logs, `NoSuchBucket` and image disk choice |
| [50. Auto deploy on push](50-auto-deploy.md) | Why commits did not deploy, Actions vs webhook, secrets and verification |
| [60. Turnstile E2E with Playwright](60-turnstile-e2e.md) | Browser-level widget/token test, evidence, trace, video and report server |
| [61. Turnstile PHPUnit coverage](61-turnstile-phpunit.md) | Server-side scenarios, what the fake proves, and what it does not |
| [70. Dokploy webhook deploy](70-dokploy-webhook-deploy.md) | `401` on `/api/application.deploy`, webhook `301 Branch Not Match`, and the working webhook trigger |
| [71. Turnstile gate form](71-turnstile-gate-form.md) | The gate loop caused by the Turnstile widget sitting outside the POST form |

## Symptom index

| Symptom | Start at |
| --- | --- |
| `target stage "X" could not be found` | 10 |
| `404 page not found` from the IP | 10 |
| `Bad Gateway` with the correct Host | 10 |
| `could not translate host name` | 10 |
| GHCR `denied` | 10 |
| Env correct in UI, wrong in service | 10 |
| Mixed Content XHR to `http://` | 20 |
| Turnstile widget or token failure | 20 |
| Turnstile server-side test failing | 61 |
| Admin account or password question | 20 |
| "What command proves this?" | 30 |
| Slack notification or where fatal errors are stored | 40 |
| `Bucket tidak ada di project ini` / AWS upload error | 40 |
| Push to `main` does not deploy | 50 |
