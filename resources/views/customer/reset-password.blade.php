<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ App\Support\Direction::of(app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ config('app.name') }} - Reset password</title>
    <style @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
        body { font-family: system-ui, sans-serif; max-width: 26rem; margin: 3rem auto; padding: 0 1rem; }
        label { display: block; margin-top: 1rem; font-weight: 600; }
        input { width: 100%; padding: .6rem; margin-top: .3rem; box-sizing: border-box; }
        button { margin-top: 1.5rem; padding: .7rem 1.2rem; }
        .error { color: #b00020; font-size: .9rem; }
        .status { color: #1b6e2c; }
    </style>
</head>

<body>
    @if (session('status'))
        <p class="status" role="status">{{ session('status') }}</p>
    @else
        <h1>Choose a new password</h1>

        <form method="POST" action="{{ route('customer.password.store') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <label>
                Email
                <input type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="email">
            </label>
            @error('email')
                <p class="error">{{ $message }}</p>
            @enderror

            <label>
                New password
                <input type="password" name="password" required autocomplete="new-password">
            </label>
            @error('password')
                <p class="error">{{ $message }}</p>
            @enderror

            <label>
                Confirm new password
                <input type="password" name="password_confirmation" required autocomplete="new-password">
            </label>

            @error('token')
                <p class="error">{{ $message }}</p>
            @enderror

            <button type="submit">Reset password</button>
        </form>
    @endif
</body>

</html>
