{{--
    One of two pages still rendered as Blade rather than as an Inertia page, both
    because a sign-in page is the one place a visitor should not have to wait for
    a bundle: it must work when JavaScript fails, and it is where password
    managers and assistive technology are most sensitive to the markup.

    That is also why app.js is not loaded here. The Inertia entry point mounts
    into an #app element this page does not have, so it takes the stylesheet and
    stops there. The one exception is Turnstile: when a site key is configured
    this page loads Cloudflare's small script, and the widget needs JavaScript.
    With no key, the page is still plain HTML and works with scripts disabled.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Masuk &middot; {{ config('app.name') }}</title>

        @fonts

        @vite('resources/css/app.css')

        @if (config('services.turnstile.site_key') && config('services.turnstile.secret_key'))
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        @endif
    </head>
    <body class="flex min-h-screen items-center justify-center bg-neutral-50 px-4 text-neutral-900 antialiased">
        <div class="w-full max-w-sm">
            {{--
                No "Belum punya akun? Daftar di sini". The form is now an
                administrator's, so the link would send every visitor to a 403. An
                account is made by an administrator and the password is handed over;
                the person receiving it signs in here.
            --}}
            <h1 class="text-lg font-semibold tracking-tight">Masuk</h1>
            <p class="mt-1 text-sm text-neutral-600">
                Akun dibuat oleh administrator.
            </p>

            <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-4">
                @csrf

                <div>
                    <label for="email" class="block text-sm font-medium">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                           autocomplete="username"
                           @class([
                               'mt-1.5 w-full rounded-md border px-3 py-2 text-sm',
                               'border-rose-400' => $errors->has('email'),
                               'border-neutral-300' => ! $errors->has('email'),
                           ])>
                    @error('email')
                        <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium">Kata sandi</label>
                    <input id="password" name="password" type="password" required
                           autocomplete="current-password"
                           @class([
                               'mt-1.5 w-full rounded-md border px-3 py-2 text-sm',
                               'border-rose-400' => $errors->has('password'),
                               'border-neutral-300' => ! $errors->has('password'),
                           ])>
                    @error('password')
                        <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <label class="flex items-center gap-2 text-sm text-neutral-700">
                    <input type="checkbox" name="remember" value="1"
                           class="size-4 rounded border-neutral-300">
                    Tetap masuk
                </label>

                @if (config('services.turnstile.site_key') && config('services.turnstile.secret_key'))
                    <div>
                        <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}"></div>
                        @error('cf-turnstile-response')
                            <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                <button type="submit" class="w-full rounded-md bg-neutral-900 px-3 py-2 text-sm font-medium text-white hover:bg-neutral-700">
                    Masuk
                </button>
            </form>

            <p class="mt-6 text-sm text-neutral-600">
                <a href="/api/documentation" class="underline underline-offset-4">Dokumentasi API</a>
            </p>
        </div>
    </body>
</html>
