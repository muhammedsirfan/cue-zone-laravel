<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Project Integrations
    |--------------------------------------------------------------------------
    |
    | Folded into the foundation's `config/sms.php` and `config/captcha.php` at
    | boot by App\Support\ProjectConfig, so a project registers a real gateway
    | without editing the foundation's files. Each `drivers` entry maps a driver
    | name (the value of SMS_DRIVER or CAPTCHA_DRIVER) to a class that implements
    | App\Contracts\SmsTransport or App\Contracts\CaptchaVerifier.
    |
    */

    'sms' => [
        'drivers' => [
            //
        ],
    ],

    'captcha' => [
        'drivers' => [
            //
        ],
    ],

];
