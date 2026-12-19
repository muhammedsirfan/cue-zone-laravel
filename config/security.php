<?php

declare(strict_types=1);

use App\Models\Customer;

return [

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | Defence in depth behind the rich-text sanitiser: the campaign and product
    | bodies are stored HTML rendered with `dangerouslySetInnerHTML`, so a tag
    | the allowlist ever lets through becomes script in every viewer's session.
    | A nonce-based `script-src` means an injected `<script>` does not run even
    | then, because the attacker cannot know the per-response nonce.
    |
    | ENFORCED by default, having been walked in a real browser: every admin and
    | settings screen, the campaign and product editors, the command palette and
    | a form round trip, with zero violations.
    |
    | It stays that way only as long as what the app loads stays on the list
    | below. Adding a CDN, an embedded map or an analytics snippet means adding
    | its origin to `extra` — otherwise the browser blocks it silently and the
    | page breaks with nothing in the server log. `CSP_ENFORCE=false` downgrades
    | to `Content-Security-Policy-Report-Only`, which blocks nothing and reports
    | everything, and is the setting to use while you work out what a new
    | dependency needs.
    |
    */

    'csp' => [

        'enabled' => env('CSP_ENABLED', true),

        /** False sends `Content-Security-Policy-Report-Only`, which blocks nothing. */
        'enforce' => env('CSP_ENFORCE', true),

        /*
        | Extra sources per directive, appended to the defaults below.
        |
        | A PROJECT declares its own in `config/project/security.php`, which is
        | merged over this key at boot, so this file stays as shipped. Entries here
        | are the foundation's own additions:
        |
        |     'img-src' => ['https://cdn.example.com'],
        */
        'extra' => [
            //
        ],

        /*
        | `style-src` keeps 'unsafe-inline' deliberately. ProseMirror and the
        | Radix primitives under shadcn inject <style> elements at runtime, so
        | removing it breaks the editor and every popover — and inline style is
        | a far weaker vector than inline script, which is nonce-gated above.
        */
        'directives' => [
            'default-src' => ["'self'"],
            'script-src' => ["'self'"],
            'style-src' => ["'self'", "'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', 'blob:'],
            'font-src' => ["'self'", 'data:'],
            'connect-src' => [
                "'self'",
                // The Firebase JS SDK registers and refreshes the push token
                // from the PAGE, so these are the app's own XHR, not the
                // service worker's. Listed unconditionally: they cost nothing
                // when push is off, and their absence is invisible until the
                // first enforced deploy silently stops issuing tokens.
                'https://firebaseinstallations.googleapis.com',
                'https://fcmregistrations.googleapis.com',
            ],
            'media-src' => ["'self'", 'blob:'],
            'worker-src' => ["'self'"],
            'manifest-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            // Clickjacking: this app is never meant to be framed, and a
            // same-origin exception would still allow a self-hosted framing
            // attack through any page that reflects a URL.
            'frame-ancestors' => ["'none'"],
        ],

        /** A `report-uri`/`report-to` endpoint, if you run one. */
        'report_uri' => env('CSP_REPORT_URI'),

    ],

    /*
    |--------------------------------------------------------------------------
    | Staff Self-Service Password Reset
    |--------------------------------------------------------------------------
    |
    | Off (the default): the login page shows no "Forgot password?" link and the
    | four reset routes answer 404, because an administrator resets staff
    | passwords and admin panel users can never reset by email. On: staff of
    | the other panels reset their own password through an emailed link.
    | Customers reset through the mobile API and are not affected either way.
    |
    | A project sets it in config/project/security.php.
    |
    */

    'staff_password_reset' => env('STAFF_PASSWORD_RESET', false),

    /*
    |--------------------------------------------------------------------------
    | API Token Lifetime
    |--------------------------------------------------------------------------
    |
    | A token of a model in `idle_models` (customers by default; a project adds
    | its own in config/project/security.php) lives until revoked, so a mobile
    | app that is used never signs its owner out. It ends after `idle_days`
    | without use (0 turns that off), and optionally at `max_days` from creation
    | however active it is. Every other token, staff included, ends
    | `staff_minutes` after creation.
    |
    | Leave SANCTUM_TOKEN_EXPIRATION empty: Sanctum applies it to every token
    | from creation, which would cut an active customer off again. Production
    | refuses to boot with both set.
    |
    */

    'tokens' => [

        'idle_days' => is_numeric($value = env('TOKEN_IDLE_DAYS')) ? max(0, (int) $value) : 90,

        /** 0 means no cap; empty or non-numeric falls back to 365. */
        'max_days' => (is_numeric($value = env('TOKEN_MAX_DAYS')) ? max(0, (int) $value) : 365) ?: null,

        /** 0, empty or non-numeric falls back to 30 days. */
        'staff_minutes' => (is_numeric($value = env('STAFF_TOKEN_MINUTES')) ? max(0, (int) $value) : 0) ?: 43200,

        /** @var list<class-string> */
        'idle_models' => [Customer::class],

    ],

    /*
    |--------------------------------------------------------------------------
    | One-Time Codes
    |--------------------------------------------------------------------------
    |
    | Codes sent by email or SMS through App\Support\Otp\OtpService. Codes are
    | stored as HMACs and a code only verifies for the purpose it was issued for.
    |
    | `limits` are counted per destination across every purpose, so a flood of
    | one kind of code cannot multiply the SMS a single number is sent. A project
    | tunes them in config/project/security.php under `otp.limits`, key by key.
    | The send locks need a cache store the web servers share (redis, database).
    |
    |   ttl_minutes            how long a code verifies
    |   cooldown_seconds       the wait between two sends from one source
    |   max_attempts           wrong codes before the code is locked
    |   per_hour               sends to one destination from one source
    |   per_hour_any_source    sends to one destination from anywhere
    |   per_day                sends to one destination from one source, since the display day began
    |   per_day_any_source     sends to one destination from anywhere, since the display day began
    |   per_hour_per_source    sends from one source to any destination
    |   max_wrong_per_day      wrong guesses per destination and purpose per display day, across
    |                          codes: a new code does not reset the budget
    |   sms_per_hour           SMS the whole app sends per hour (OTP only), to bound pumping cost
    |   sms_per_day            SMS the whole app sends per display day
    |
    | A source is the client IP, an IPv6 address by its /64. A cap below 1 is off.
    | A send from another source never cancels a pending code, and each source
    | has its own daily budget, so someone else's sends cannot use up the owner's.
    |
    | `sms_country_prefixes` (env OTP_SMS_COUNTRY_PREFIXES, comma separated, for
    | example `+1,+44`) limits SMS to those calling codes; empty allows all.
    |
    | `fixed_code` stands in for the random code of an SMS to a destination that
    | starts with one of `fixed_code_destinations` (comma separated: a prefix of
    | at least eight digits after the `+`, or an exact number), and only in local,
    | testing and development: test numbers need no gateway. ProductionConfigCheck
    | refuses to boot with it set.
    |
    */

    'otp' => [

        'limits' => [
            'ttl_minutes' => 5,
            'cooldown_seconds' => 45,
            'max_attempts' => 5,
            'per_hour' => 5,
            'per_hour_any_source' => 10,
            'per_day' => 10,
            'per_day_any_source' => 30,
            'per_hour_per_source' => 30,
            'max_wrong_per_day' => 10,
            'sms_per_hour' => 300,
            'sms_per_day' => 2000,
        ],

        'sms_country_prefixes' => env('OTP_SMS_COUNTRY_PREFIXES'),

        'fixed_code' => env('OTP_FIXED_CODE'),

        'fixed_code_destinations' => env('OTP_FIXED_CODE_DESTINATIONS'),

    ],

];
