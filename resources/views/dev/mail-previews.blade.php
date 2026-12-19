<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Mail previews</title>
    <style @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
        body { font-family: system-ui, sans-serif; margin: 1rem; }
        nav { display: flex; flex-wrap: wrap; gap: .5rem 1.5rem; margin-bottom: 1rem; }
        iframe { width: 100%; height: 80vh; border: 1px solid #ccc; }
        pre { white-space: pre-wrap; background: #f4f4f5; padding: 1rem; }
    </style>
</head>
<body>
    <nav>
        @foreach ($labels as $name => $label)
            <a href="{{ route('dev.mail-previews', ['mail' => $name, 'locale' => $locale]) }}" @if ($name === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        <span>|</span>
        @foreach ($locales as $code)
            <a href="{{ route('dev.mail-previews', ['mail' => $key, 'locale' => $code]) }}" @if ($code === $locale) aria-current="page" @endif>{{ $code }}</a>
        @endforeach
    </nav>

    <h1>{{ $preview['subject'] }}</h1>
    <iframe title="HTML part" srcdoc="{{ $preview['html'] }}"></iframe>
    <h2>Plain text part</h2>
    <pre>{{ $preview['text'] }}</pre>
</body>
</html>
