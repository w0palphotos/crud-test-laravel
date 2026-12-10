# Turnstile E2E with Playwright

## What this layer proves

PHPUnit (`tests/Feature/Web/TurnstileLoginTest.php`) covers the server contract with `Http::fake`. The detailed scenario list and what that fake proves are in [61-turnstile-phpunit.md](61-turnstile-phpunit.md). Playwright covers what only a browser can: the widget script, the hidden token, form submission, and the dashboard that follows. It cannot replace the PHPUnit cases, and it does not need to.

Spec: `tests/e2e/turnstile.spec.ts`. Config: `playwright.config.ts` at the repo root with `testDir: './tests/e2e'`.

A separate spec, `tests/e2e/turnstile-bypass.spec.ts`, tries the obvious bypass paths and asserts they fail:

| Attempt | Expected |
| --- | --- |
| Forged token set on the hidden field | Cloudflare rejects it; login stays on `/login` |
| Empty token | Rejected; login stays on `/login` |
| Direct HTTP POST with a forged token and valid credentials | Not authenticated; `/dashboard` still redirects to `/login` |

Current result: `3 passed`. These are negative tests, not a bypass or CAPTCHA solver. `tests/e2e/turnstile.spec.ts` is unchanged and still covers the widget render, missing-token UI path, and the (currently blocked) happy path.

Core scenarios:

| Scenario | Assertion |
| --- | --- |
| Widget renders | `.cf-turnstile` visible, `turnstile/v0/api.js` requested, CSRF hidden field present |
| Missing token | Removing `input[name="cf-turnstile-response"]` and submitting shows `Verifikasi manusia gagal` and stays on `/login` |
| Valid login | Cloudflare widget supplies a token, POST succeeds, URL reaches `/dashboard`, chart canvas visible |

## Current status

- Passed on the local run: widget renders, and removing the hidden token blocks `/login` with the expected message. The failure-path screenshot and browser log are attached.
- Failed on the local run: the verified-token test. Chromium showed the interactive `Verify you are human` checkbox and never injected a token within 45 seconds, so the spec stopped before submitting. This is a browser automation limitation, not a server validation regression. A real browser session or a Cloudflare test key with the matching hostname is still needed for the happy path.

That distinction matters: the missing-token test proves the server rejects an empty token even when the widget is present; it does not prove that Cloudflare accepts a token from this hostname. The happy-path evidence needs either a human or a test-mode key setup.

## Dependencies and credentials

```sh
npm install -D @playwright/test @types/node
npx playwright install chromium
```

The spec reads credentials from the environment:

```sh
export E2E_BASE_URL=https://crud.w0pal.my.id
export E2E_EMAIL=<demo-admin-email>
export E2E_PASSWORD=<demo-admin-password>
```

Never commit those values. A dedicated demo administrator was created for this run; its password lives only in a local scratch file, not in the repo. To recreate one, use `php artisan admin:ensure` inside the app container. Its hidden prompt needs a TTY; a non-interactive shell can create the account through the `User` model instead, with the same password policy.

Use real widget keys with `crud.w0pal.my.id` allowed. Cloudflare's dummy keys return `hostname: example.com`, so this app's hostname check rejects them on the real domain.

## Running

```sh
npx playwright test --config=playwright.config.ts tests/e2e/turnstile.spec.ts
```

Do not pass `--reporter` on the command line — it overrides the configured HTML reporter and the web report stops updating.

Configured evidence:
- `trace: 'on'`, `screenshot: 'on'`, `video: 'on'`
- HTML report: `tests/e2e/reports/html`
- JSON results: `tests/e2e/reports/results.json`
- Traces/videos: `tests/e2e/results`
- Each `test.step()` attaches its own PNG and JSON, so a passing step is still visible in the report

Serve the report on all interfaces:

```sh
npx playwright show-report tests/e2e/reports/html --host 0.0.0.0 --port 9323
```

Then open `http://<LAN-or-Tailscale-IP>:9323`. The output folder is non-default, so it must be passed as the first argument.

## Reading the evidence

| File in report | What it shows |
| --- | --- |
| `login-dom.json` | Script URL, CSRF length, page URL |
| `login-loaded-screenshot.png` | Widget rendered before submission |
| `missing-token-error-screenshot.png` | Validation error after the hidden token is removed |
| `turnstile-token.json` | Token length and first/last four characters only, never the full token |
| `widget-solved-screenshot.png` | Login form with token present |
| `dashboard-chart-screenshot.png` | Chart after a successful login |
| `dashboard-state.json` | Canvas count and visible legend labels |
| `browser-log.json` | Console messages, page errors, failed requests, POST `/login` status |

If the widget never produces a token in headless Chromium, `expect.poll` fails after 45 seconds and the attached screenshot shows the widget state. That is a real browser-environment result, not a server failure.

## Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| `E2E_EMAIL`/`E2E_PASSWORD` skip | Env not exported | Export them before running |
| `target page, context or browser has been closed` | Browser binary/deps missing | `npx playwright install chromium`, verify `/usr/bin/chromium --version` |
| `ERR_CONNECTION_REFUSED` on report port | No report server running | Start `show-report` with the explicit output folder |
| Token poll times out | Widget blocked automation or hostname not allowed | Use real keys, allow `crud.w0pal.my.id`, inspect the attached widget screenshot |
| Mixed Content error in browser log | Server generated `http://` URLs | Confirm `URL::forceScheme('https')` is deployed; hard-reload |
