<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Super Admin Sign-In Code
    |--------------------------------------------------------------------------
    |
    | When on, a Super Admin's correct password is followed by a one-time code
    | mailed to their address before they are signed in. Off: every panel
    | signs in with email and password only.
    |
    */

    'admin_sign_in_code' => (bool) env('ADMIN_SIGN_IN_CODE', false),

    /*
    |--------------------------------------------------------------------------
    | Project Content Security Policy Sources
    |--------------------------------------------------------------------------
    |
    | Merged over `security.csp.extra` at boot, and appended to the matching
    | directive in `config/security.php`. Add an origin here rather than editing
    | the foundation's file, which a project may not touch.
    |
    | A blocked origin produces no server-side error — the browser refuses it
    | silently and the feature simply does not work. Set `CSP_ENFORCE=false`
    | while working out what a new dependency needs, then list it here.
    |
    |     'img-src' => ['https://cdn.example.com'],
    |     'script-src' => ['https://analytics.example.com'],
    |
    */

    'csp' => [

        'extra' => [
            //
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Idle-Expiring Token Models
    |--------------------------------------------------------------------------
    |
    | Model classes whose API tokens end after `security.tokens.idle_days`
    | without use, instead of a fixed time after creation. Appended to the
    | foundation's list, which holds `Customer`:
    |
    |     'idle_models' => [App\Models\Engineer::class],
    |
    */

    'tokens' => [

        'idle_models' => [],

    ],

    /*
    |--------------------------------------------------------------------------
    | One-Time Code Limits
    |--------------------------------------------------------------------------
    |
    | Merged over `security.otp.limits` in `config/security.php` at boot by
    | App\Support\ProjectConfig, key by key. Set only what the project changes:
    |
    |     'limits' => ['per_day' => 10, 'ttl_minutes' => 10],
    |
    */

    'otp' => [

        'limits' => [
            //
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Staff Self-Service Password Reset
    |--------------------------------------------------------------------------
    |
    | Replaces `security.staff_password_reset` in `config/security.php` at boot
    | by App\Support\ProjectConfig. Set it to true when staff of a non-admin
    | panel reset their own password: the login page shows "Forgot password?"
    | and the staff reset routes open. Leave it null to keep the foundation
    | value, which STAFF_PASSWORD_RESET sets and which is off by default.
    |
    */

    'staff_password_reset' => null,

];
