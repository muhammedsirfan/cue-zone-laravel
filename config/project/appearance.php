<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Appearance
    |--------------------------------------------------------------------------
    |
    | Replaces `appearance.default` in `config/appearance.php` at boot by
    | App\Support\ProjectConfig: `light`, `dark` or `system`. Leave it null to keep
    | the foundation value, which APP_DEFAULT_APPEARANCE sets and which is
    | `system` by default.
    |
    */

    'default' => null,

    /*
    |--------------------------------------------------------------------------
    | Browser Chrome
    |--------------------------------------------------------------------------
    |
    | Replaces `appearance.chrome.light` and `appearance.chrome.dark`: the
    | `theme-color` of the browser toolbar in each colour scheme. Leave them null
    | to keep the foundation's page-background neutrals. When you change
    | `light`, change `theme_color` and `background_color` in
    | public/manifest.webmanifest to match.
    |
    */

    'chrome' => [
        'light' => null,
        'dark' => null,
    ],

];
