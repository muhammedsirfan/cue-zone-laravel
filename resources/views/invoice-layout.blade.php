<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | {{ $ticket->number ?? 'Cue Zone' }}</title>
    <style nonce="{{ Vite::cspNonce() }}">
        * { box-sizing:border-box }
        body { font:16px/1.5 system-ui,sans-serif; background:#f3f6f8; color:#172b35; margin:0 }
        main { max-width:850px; margin:4vh auto; padding:clamp(16px,5vw,48px); background:white; border-radius:16px }
        h1,h2,p { margin:0 0 12px; overflow-wrap:anywhere }
        h2 { font-size:18px }
        a { color:#066964 }
        section,footer { border-top:1px solid #d8e0e3; padding-top:20px; margin-top:20px }
        nav,header,.row { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:16px }
        button,input,textarea,select { border:1px solid #b0c0c6; padding:9px; font:inherit; border-radius:6px; max-width:100% }
        textarea,select,input { width:100%; min-width:0 }
        textarea { resize:vertical }
        label { display:block; margin-bottom:12px }
        .line label { margin:0 }
        .row label { flex:1; min-width:160px }
        .muted { color:#47616b; font-size:14px }
        .logo { max-height:56px; max-width:180px }
        button { cursor:pointer; background:white; color:#164853 }
        .primary { background:#066964; color:white; border-color:#066964 }
        .danger,[role=alert] { color:#a32626 }
        .line { display:grid; grid-template-columns:3fr 1fr 1.4fr auto; gap:8px; align-items:end; margin:12px 0 }
        label { font-size:14px; min-width:0 }
        table { width:100%; border-collapse:collapse; font-variant-numeric:tabular-nums }
        td,th { text-align:right; padding:10px 4px; border-bottom:1px solid #dde5e8 }
        td:first-child,th:first-child { text-align:left; overflow-wrap:anywhere }
        tr { break-inside:avoid }
        @media(max-width:550px) { .line { grid-template-columns:1fr 1fr } table { font-size:12px } }
        @media print { nav,.controls { display:none } body { background:white } main { margin:0; padding:0 } }
    </style>
</head>
<body>
<main>
    @if($errors->any())
        <p role="alert">{{ $errors->first() }}</p>
    @endif
    @yield('content')
</main>
</body>
</html>
