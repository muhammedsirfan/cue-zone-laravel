<?php

declare(strict_types=1);

use App\Support\Captcha\FakeCaptcha;
use App\Support\Captcha\NullCaptcha;
use App\Support\Captcha\TurnstileCaptcha;

return [

    /*
    |--------------------------------------------------------------------------
    | CAPTCHA Driver
    |--------------------------------------------------------------------------
    |
    | The key of `drivers` that App\Contracts\CaptchaVerifier resolves to.
    | `turnstile` checks Cloudflare Turnstile. `fake` accepts the answer `pass`
    | and ProductionConfigCheck refuses it in production. `none` is for a project
    | that uses no CAPTCHA: nothing asks for one. It is the default, so a public
    | staging site never accepts the known answer `pass`; local work sets `fake`.
    |
    */

    'driver' => env('CAPTCHA_DRIVER', 'none'),

    /*
    |--------------------------------------------------------------------------
    | CAPTCHA Drivers
    |--------------------------------------------------------------------------
    |
    | Driver name => App\Contracts\CaptchaVerifier class. A project adds its own
    | in `config/project/integrations.php` under `captcha.drivers`, which
    | App\Support\ProjectConfig folds in at boot.
    |
    */

    'drivers' => [
        'turnstile' => TurnstileCaptcha::class,
        'fake' => FakeCaptcha::class,
        'none' => NullCaptcha::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Keys
    |--------------------------------------------------------------------------
    |
    | The site key goes to the page and to API clients; the secret never leaves
    | the server. `hostnames` lists the hostnames Turnstile may report for a
    | solved token (comma separated); empty accepts any, so set it in production.
    |
    */

    'site_key' => env('CAPTCHA_SITE_KEY'),

    'secret' => env('CAPTCHA_SECRET'),

    'hostnames' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('CAPTCHA_HOSTNAMES', ''))))),

    /*
    |--------------------------------------------------------------------------
    | Where It Applies
    |--------------------------------------------------------------------------
    |
    | A sign-in asks for an answer once its `email|ip` key has failed
    | `after_failures` times, or its address has failed `ip_after_failures`
    | times against any emails, within `window_minutes` of the first failure.
    | `staff` is the web login and `customer` the customer API login.
    |
    | A code-request endpoint that calls App\Support\Captcha\OtpRequestGate asks
    | once an address has requested more than `otp_after_requests` codes within
    | `otp_window_minutes` (`otp` switches it off).
    |
    | A wrong or expired answer counts against its address; past `refusal_limit`
    | of them within `refusal_window_seconds` the address is refused without the
    | provider being asked again. Refusals never feed a sign-in lockout.
    |
    */

    'after_failures' => (int) env('CAPTCHA_AFTER_FAILURES', 3),

    'ip_after_failures' => (int) env('CAPTCHA_IP_AFTER_FAILURES', 10),

    'window_minutes' => (int) env('CAPTCHA_WINDOW_MINUTES', 30),

    'otp_after_requests' => (int) env('CAPTCHA_OTP_AFTER_REQUESTS', 5),

    'otp_window_minutes' => (int) env('CAPTCHA_OTP_WINDOW_MINUTES', 60),

    'refusal_limit' => (int) env('CAPTCHA_REFUSAL_LIMIT', 10),

    'refusal_window_seconds' => (int) env('CAPTCHA_REFUSAL_WINDOW_SECONDS', 300),

    'staff' => (bool) env('STAFF_CAPTCHA', true),

    'customer' => (bool) env('CUSTOMER_CAPTCHA', true),

    'otp' => (bool) env('OTP_CAPTCHA', true),

];
