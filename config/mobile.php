<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Supported Locales
    |--------------------------------------------------------------------------
    |
    | The languages the mobile API will switch to from `Accept-Language`.
    | Anything else falls back to `app.locale`, so an unexpected header can
    | never select a language the project has no translations for.
    |
    */

    'locales' => array_values(array_filter(array_map(
        mb_trim(...),
        explode(',', (string) env('MOBILE_LOCALES', 'en,ar')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Customer Data Sources
    |--------------------------------------------------------------------------
    |
    | Classes implementing App\Contracts\ErasesCustomerData: every table that
    | holds personal data about a customer beyond the ones the foundation owns
    | (tokens, devices, notifications, reset tokens, audit rows).
    |
    | A project appends its own in config/project/mobile.php rather than editing
    | this list. It is a LIST, so entries append rather than replace.
    |
    */

    'erasers' => [
        App\Models\CustomerNotificationPreference::class,
        App\Models\ApiUpload::class,
        App\Support\Privacy\Sources\OneTimeCodeSource::class,
        App\Support\Privacy\Sources\CustomerCampaignFilterSource::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | App Status
    |--------------------------------------------------------------------------
    |
    | Served, unauthenticated, by GET /api/v1/app/status. The app reads it on
    | start to show a maintenance screen or force an update, so changing a value
    | takes effect without shipping a build.
    |
    | `features` is a comma separated list of `name:bool` pairs (a bare name means
    | true), for example `new_home:true,beta_chat:false`.
    |
    */

    'maintenance' => [
        'active' => (bool) env('MOBILE_MAINTENANCE', false),
        'message' => env('MOBILE_MAINTENANCE_MESSAGE'),
    ],

    'platforms' => [
        'android' => [
            'min_version' => env('MOBILE_ANDROID_MIN_VERSION'),
            'latest_version' => env('MOBILE_ANDROID_LATEST_VERSION'),
            'store_url' => env('MOBILE_ANDROID_STORE_URL'),
        ],
        'ios' => [
            'min_version' => env('MOBILE_IOS_MIN_VERSION'),
            'latest_version' => env('MOBILE_IOS_LATEST_VERSION'),
            'store_url' => env('MOBILE_IOS_STORE_URL'),
        ],
    ],

    'features' => (string) env('MOBILE_FEATURES', ''),

    /*
    |--------------------------------------------------------------------------
    | Rate Limits
    |--------------------------------------------------------------------------
    |
    | Requests per minute for the named limiters in MobileApiServiceProvider.
    | `public` covers the routes the app calls before it has a token, one bucket
    | per IP. A project overrides it in config/project/mobile.php, which is
    | merged over this key, or with MOBILE_PUBLIC_RATE_LIMIT.
    |
    */

    'rate_limits' => [
        'public' => (int) env('MOBILE_PUBLIC_RATE_LIMIT', 60),
    ],

];
