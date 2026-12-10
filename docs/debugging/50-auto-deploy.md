# Auto deploy on push

## Why commits did nothing

Evidence from 2026-12-09:

```sh
gh api repos/w0palphotos/crud-test-laravel/hooks --jq 'length'
# 0
find .github/workflows -type f
# (empty before this page was written)
```

The Dokploy app form showed **Trigger Type: On Push**, but no GitHub webhook existed and no workflow called Dokploy. The setting alone does not deploy — something must reach Dokploy when GitHub receives a push.

## Two valid setups

| Setup | How it triggers | When to use |
| --- | --- | --- |
| GitHub Actions (used here) | Workflow POSTs `DOKPLOY_WEBHOOK_URL` with `x-github-event: push` | Dokploy panel is behind a tunnel; gives a green check like Vercel |
| Dokploy GitHub App webhook | GitHub POSTs directly to a public Dokploy webhook endpoint | Simpler, but needs a permanently reachable public URL and no duplicate trigger |

This repo uses Actions. `.github/workflows/deploy.yml` runs on push to `main`, POSTs the webhook URL, waits for `https://crud.w0pal.my.id/api/documentation` to return `302`, and updates a **Dokploy** check run.

The API-key route (`POST /api/application.deploy` with `x-api-key`) is not reliable from GitHub Actions in this setup: it returns `401 Unauthorized` even when the key fingerprint matches the database row. Use the webhook instead. See [70. Dokploy webhook deploy](70-dokploy-webhook-deploy.md).

## Configure secrets

1. Dokploy → app → **Deployments** → copy the webhook URL (`/api/deploy/<refreshToken>`). Treat it as a credential; never paste it in chat or commit it.
2. GitHub repo → **Settings → Secrets and variables → Actions → New repository secret**:
   - `DOKPLOY_WEBHOOK_URL` = that URL
   - `APP_URL` = `https://crud.w0pal.my.id`
3. If the Dokploy GitHub App is installed on this repo, point its webhook at a harmless endpoint such as `https://dokploy.w0pal.my.id/api/health` so it does not deploy a second time. The Actions workflow is the only trigger.

The panel is reachable here at `https://dokploy.w0pal.my.id` (health check 200) and through the Funnel at `https://takamatsu.tailb43e01.ts.net:10000`, which proxies `127.0.0.1:3000`.

## Webhook-only alternative

Keep **Trigger Type: On Push** in Dokploy and make sure the GitHub webhook is:

| Field | Value |
| --- | --- |
| URL | Public Dokploy webhook endpoint, e.g. `https://dokploy.w0pal.my.id/api/...` |
| Content type | `application/json` |
| Events | `push` |
| Active | yes |

Verify with:

```sh
gh api repos/w0palphotos/crud-test-laravel/hooks \
  --jq '.[] | {active, url: .config.url, events}'
```

Do not run both webhook and Actions triggers unless you accept two deploys per push.

## Verify

```sh
gh run list --repo w0palphotos/crud-test-laravel --limit 3
curl -sS -o /dev/null -w '%{http_code}\n' https://crud.w0pal.my.id/login
```

Expected: a **Dokploy** check with success after a push, `200` on the public login page, and `302` on `/api/documentation`. The workflow fails fast if `DOKPLOY_WEBHOOK_URL` is missing.

## Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| No Actions run after push | Workflow not on `main` or file not pushed | Confirm `.github/workflows/deploy.yml` exists on remote `main` |
| `DOKPLOY_WEBHOOK_URL secret is missing` | Secret not added | Add the repository webhook URL from Dokploy Deployments |
| `301 Branch Not Match` | Missing `x-github-event: push`, wrong branch, or wrong webhook token | Send the `push` header, use the app's branch (`main`), and copy a fresh webhook URL |
| `401 Unauthorized` on `/api/application.deploy` | API-key route is blocked/unreliable from GitHub Actions | Use the webhook path above; do not debug the API key for this repo |
| Two deployments per push | Webhook and Actions both active | Point the GitHub App webhook to `/api/health` |
| Check green but app stale | Deploy failed after trigger or registry push blocked | Check Dokploy deployment logs; disable registry rollback if needed |
