<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    dir="{{ $page['props']['direction'] ?? 'ltr' }}"
    data-default-appearance="{{ $defaultAppearance ?? 'system' }}"
    @class(['dark' => ($appearance ?? 'system') == 'dark'])
>

<head>
    <meta charset="utf-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1, viewport-fit=cover"
    >

    {{-- Inline script to detect system dark mode preference and apply it immediately --}}
    <script @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
        (function() {
            const appearance = '{{ $appearance ?? 'system' }}';

            if (appearance === 'system') {
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                if (prefersDark) {
                    document.documentElement.classList.add('dark');
                }
            }
        })();
    </script>

    {{-- Inline style to set the HTML background color based on our theme in app.css --}}
    <style @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
        html {
            background-color: oklch(0.99 0 0);
        }

        html.dark {
            background-color: oklch(0.2 0 0);
            ;
        }

        html {
            height: 100dvh;
            overflow: hidden;
        }
    </style>

    <title data-inertia>{{ config('app.name', 'Laravel') }}</title>

    {{-- Link previews (WhatsApp, Slack, iMessage) read these without running JS,
         so they live outside x-inertia::head. --}}
    <meta
        name="description"
        content="{{ config('app.description') }}"
    >
    <meta
        property="og:type"
        content="website"
    >
    <meta
        property="og:title"
        content="{{ config('app.name', 'Laravel') }}"
    >
    <meta
        property="og:description"
        content="{{ config('app.description') }}"
    >
    <meta
        property="og:site_name"
        content="{{ config('app.name', 'Laravel') }}"
    >
    <meta
        property="og:url"
        content="{{ url()->current() }}"
    >
    <meta
        property="og:image"
        content="{{ asset('icons/icon-512.png') }}"
    >
    <meta
        name="twitter:card"
        content="summary"
    >

    <link
        rel="icon"
        href="/favicon.ico"
        sizes="any"
    >
    <link
        rel="icon"
        href="/favicon.svg"
        type="image/svg+xml"
    >
    <link
        rel="icon"
        href="/favicon-32x32.png"
        type="image/png"
        sizes="32x32"
    >
    <link
        rel="icon"
        href="/favicon-16x16.png"
        type="image/png"
        sizes="16x16"
    >
    <link
        rel="apple-touch-icon"
        href="/apple-touch-icon.png"
    >

    {{-- PWA. A manifest theme_color cannot be theme-aware, so the paired meta
         tags below carry the light/dark chrome colours from
         config/appearance.php. --}}
    <link
        rel="manifest"
        href="/manifest.webmanifest"
    >
    <meta
        name="theme-color"
        media="(prefers-color-scheme: light)"
        content="{{ config('appearance.chrome.light') }}"
    >
    <meta
        name="theme-color"
        media="(prefers-color-scheme: dark)"
        content="{{ config('appearance.chrome.dark') }}"
    >
    {{-- Both names: `mobile-web-app-capable` is the standard Chrome wants and
         warns about the absence of, while iOS still reads the `apple-` one. --}}
    <meta
        name="mobile-web-app-capable"
        content="yes"
    >
    <meta
        name="apple-mobile-web-app-capable"
        content="yes"
    >
    <meta
        name="apple-mobile-web-app-title"
        content="{{ config('app.name', 'Laravel') }}"
    >
    <meta
        name="apple-mobile-web-app-status-bar-style"
        content="default"
    >

    @fonts

    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
    <x-inertia::head />
</head>
<body class="bg-sidebar font-sans antialiased">
    <x-inertia::app />
</body>

   

</html>
