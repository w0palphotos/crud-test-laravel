# Dokploy webhook deploy

## Symptom

`.github/workflows/deploy.yml` returned:

```text
Dokploy HTTP 401
{"message":"Unauthorized"}
```

The workflow reached Dokploy, but `POST /api/application.deploy` rejected the API key.

## Cause

The API key existed in the database and its SHA-256 fingerprint matched the value sent by GitHub Actions, but Dokploy still returned `401 Unauthorized` for that key. A directly inserted key with the same hash format worked from the host, so the API-key path is not reliable for GitHub Actions in this setup.

The working trigger is Dokploy's deployment webhook:

```text
POST /api/deploy/<refreshToken>
x-github-event: push
Content-Type: application/json
```

The `x-github-event: push` header is required. Without it, Dokploy returns `301 Branch Not Match` even with a correct `ref` in the body.

## Working workflow trigger

```yaml
- name: Trigger Dokploy
  env:
    DOKPLOY_WEBHOOK_URL: ${{ secrets.DOKPLOY_WEBHOOK_URL }}
  run: |
    test -n "$DOKPLOY_WEBHOOK_URL" || { echo "DOKPLOY_WEBHOOK_URL secret is missing"; exit 1; }
    set +e
    response=$(curl -4 -sS -w '\n%{http_code}' \
      -X POST "$DOKPLOY_WEBHOOK_URL" \
      -H 'x-github-event: push' \
      -H 'Content-Type: application/json' \
      -d "{\"ref\":\"refs/heads/${GITHUB_REF_NAME}\",\"repository\":{\"name\":\"${GITHUB_REPOSITORY#*/}\"},\"head_commit\":{\"id\":\"${GITHUB_SHA}\"}}")
    curl_status=$?
    set -e
    echo "curl_exit=$curl_status"
    code=$(printf '%s' "$response" | tail -n 1)
    body=$(printf '%s' "$response" | sed '$d')
    echo "Dokploy HTTP $code"
    printf '%s\n' "$body"
    test "$code" = "200" -o "$code" = "201" -o "$code" = "204"
```

The workflow also waits for:

```sh
curl -fsS --retry 60 --retry-delay 3 --retry-all-errors \
  "$APP_URL/login" > /dev/null

code=$(curl -sS -o /dev/null -w '%{http_code}' \
  --retry 60 --retry-delay 3 --retry-all-errors \
  "$APP_URL/api/documentation")
test "$code" = "302"
```

## Setup

1. Dokploy → app → **Deployments** → copy the webhook URL (`/api/deploy/<refreshToken>`).
2. GitHub → **Settings → Secrets and variables → Actions** → add:
   - `DOKPLOY_WEBHOOK_URL` = the webhook URL
   - `APP_URL` = `https://crud.w0pal.my.id`
3. Keep Dokploy app **Trigger Type: On Push** and `autoDeploy` enabled.
4. Make sure the app branch is `main` and the webhook payload branch matches.
5. If a Dokploy GitHub App webhook is also installed, point it at `/api/health` so it does not deploy twice.

## Verify

```sh
gh run list --repo w0palphotos/crud-test-laravel --limit 3
curl -sS -o /dev/null -w '%{http_code} %{redirect_url}\n' \
  https://crud.w0pal.my.id/api/documentation
```

Expected after a successful deploy: a **Dokploy** check with `success`, and:

```text
302 https://crud.w0pal.my.id/api/documentation/entry
```

## Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| `DOKPLOY_WEBHOOK_URL secret is missing` | Secret not added | Add the webhook URL from Dokploy Deployments |
| `301 Branch Not Match` | Missing `x-github-event: push`, wrong branch, or stale webhook token | Send the `push` header, use `main`, and copy a fresh webhook URL |
| `404 Application Not Found` | Wrong webhook token/URL | Copy the webhook URL from the correct app |
| `400 Automatic deployments are disabled` | `autoDeploy` is off | Enable auto deploy on the app |
| `200` but app still old | Build/registry issue after trigger | Check Dokploy deployment logs; the webhook returns before the build finishes |
| `401` on `/api/application.deploy` | API-key route is not reliable here | Use the webhook path; do not chase the API key |

## Cleanup

The API-key secret and `DOKPLOY_API_URL` / `DOKPLOY_APP_ID` are no longer used by `.github/workflows/deploy.yml`. Delete them if you do not use the Dokploy API elsewhere.