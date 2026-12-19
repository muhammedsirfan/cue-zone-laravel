<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ App\Support\Direction::of(app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ config('app.name') }} - {{ __('mail.unsubscribe_page.title') }}</title>
    <style @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
        body { font-family: system-ui, sans-serif; max-width: 26rem; margin: 3rem auto; padding: 0 1rem; }
        button { margin-top: 1.5rem; padding: .7rem 1.2rem; }
        .status { color: #1b6e2c; }
    </style>
</head>

<body>
    <h1>{{ __('mail.unsubscribe_page.title') }}</h1>

    @if ($done)
        <p class="status" role="status">{{ __('mail.unsubscribe_page.done', ['what' => $what]) }}</p>
    @else
        <p>{{ __('mail.unsubscribe_page.confirm', ['what' => $what]) }}</p>

        {{-- A GET never opts out: mail scanners and link previews open links. Only this POST does. --}}
        <form method="POST" action="{{ $action }}">
            <button type="submit">{{ __('mail.unsubscribe_page.button') }}</button>
        </form>
    @endif
</body>

</html>
