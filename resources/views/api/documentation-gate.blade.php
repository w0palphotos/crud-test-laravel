<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dokumentasi API &middot; {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
              background: #fafafa; font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #171717; }
        .card { width: min(100% - 2rem, 26rem); background: white; border: 1px solid #e5e5e5; border-radius: 12px;
                padding: 1.5rem; box-shadow: 0 10px 30px rgba(0,0,0,.05); }
        h1 { font-size: 1.15rem; margin: 0 0 .35rem; }
        p { font-size: .9rem; line-height: 1.5; color: #525252; margin: 0 0 1rem; }
        .cf-turnstile { margin: 1rem 0; }
        .error { font-size: .85rem; color: #b91c1c; margin-top: .5rem; }
        .muted { font-size: .8rem; color: #737373; }
    </style>
</head>
<body>
<div class="card">
    <h1>Dokumentasi API</h1>
    <p>Selesaikan verifikasi manusia di bawah untuk membuka Swagger UI dan spesifikasi API.</p>

    <form method="POST" action="{{ route('api.documentation.verify') }}">
        @csrf

        @if (config('services.turnstile.site_key') && config('services.turnstile.secret_key'))
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}" data-action="api-documentation"></div>
        @endif

        @error('cf-turnstile-response')
            <p class="error">{{ $message }}</p>
        @enderror

        <button type="submit" style="width:100%;margin-top:1rem;padding:.65rem 1rem;border:0;border-radius:8px;background:#171717;color:white;font-weight:600;cursor:pointer;">
            Buka Dokumentasi API
        </button>
    </form>

    @unless (config('services.turnstile.site_key') && config('services.turnstile.secret_key'))
        <p class="muted" style="margin-top:1rem;">
            Konfigurasi Turnstile belum diatur, sehingga dokumentasi API tidak dapat dibuka.
        </p>
    @endunless

    <p class="muted" style="margin-top:1rem;">Verifikasi berlaku sekitar 30 menit.</p>
</div>
</body>
</html>
