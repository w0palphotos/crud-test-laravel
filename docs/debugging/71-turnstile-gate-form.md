# Turnstile documentation gate form

## Symptom

Opening `/api/documentation/entry` and clicking **Buka Dokumentasi API** returns:

```text
Verifikasi manusia gagal. Muat ulang halaman dan coba lagi.
```

The page reloads, the Turnstile widget resets, and the same error repeats — even in a normal browser.

## Cause

The Turnstile widget was outside the `<form>` that submits the gate:

```blade
<div class="cf-turnstile" ...></div>

<form method="POST" action="/api/documentation/entry">
    @csrf
    <button>Buka Dokumentasi API</button>
</form>
```

Cloudflare injects the token into a hidden input inside the widget. Because the widget was not inside the form, that hidden input was not submitted. The controller received an empty token, returned the error, and the browser reloaded the page. The widget reset, so the loop repeated.

The login page had the widget inside its form; the documentation gate did not.

## Fix

Move the widget and its script inside the form, before the submit button:

```blade
<form method="POST" action="{{ route('api.documentation.verify') }}">
    @csrf

    @if (config('services.turnstile.site_key') && config('services.turnstile.secret_key'))
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        <div class="cf-turnstile"
             data-sitekey="{{ config('services.turnstile.site_key') }}"
             data-action="api-documentation"></div>
    @endif

    @error('cf-turnstile-response')
        <p class="error">{{ $message }}</p>
    @enderror

    <button type="submit">Buka Dokumentasi API</button>
</form>
```

Added a regression test that parses the gate page and asserts:

- the `.cf-turnstile` element is inside a `<form>`,
- it has `data-action="api-documentation"`,
- the **Buka Dokumentasi API** button is inside that form.

Test result: `4 passed (11 assertions)` for the gate test; `9 passed (22 assertions)` with the documentation API tests.

## Verify after deploy

```sh
curl -sS https://crud.w0pal.my.id/api/documentation/entry -o /tmp/gate.html
```

The HTML must show the script and `.cf-turnstile` div inside the `<form>`, before the submit button. Then load the page in a normal browser, solve the Turnstile challenge, click **Buka Dokumentasi API**, and confirm it redirects to `/api/documentation` instead of returning to the gate.

If the page still looks old after deploy, do a hard refresh or bypass the cache:

```sh
curl -sS 'https://crud.w0pal.my.id/api/documentation/entry?ts=1'
```

The gate page has `Cache-Control: no-cache, private`, but an intermediary or browser cache can still show the previous HTML. The deploy itself should clear application view cache.

## Still failing after the markup fix

Check, in order:

1. The page source contains the widget inside the form (not before it).
2. The browser console/network shows the Turnstile script loading and the widget rendering.
3. The site key and secret are both configured; the controller fails closed if either is missing.
4. Cloudflare siteverify returns `success: true`, `action: api-documentation`, and `hostname` equal to the request host.
5. The session survives the redirect: `SESSION_DRIVER` and the session cookie/domain are correct. If the marker is not stored, the middleware redirects back to the gate and the old token is single-use, producing a loop.
6. If the widget renders but the token is rejected, check the Cloudflare dashboard hostname allowed list and the site key; a test key may not match the production hostname.