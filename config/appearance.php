<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Appearance
    |--------------------------------------------------------------------------
    |
    | The colour scheme a visitor gets before they pick one in Settings ›
    | Appearance: `light`, `dark` or `system` (follow the device). Anything else
    | is read as `system`.
    |
    | This is the one place it is set. The server renders the first paint from it
    | and hands it to the client in the document, so the two cannot disagree and
    | the page cannot flash the wrong scheme. A project sets it in
    | config/project/appearance.php.
    |
    */

    'default' => env('APP_DEFAULT_APPEARANCE', 'system'),

    /*
    |--------------------------------------------------------------------------
    | Browser Chrome
    |--------------------------------------------------------------------------
    |
    | The `theme-color` the browser and an installed app paint their toolbar
    | and status bar with, one per colour scheme. The defaults match the page
    | background so the chrome blends in; set both to the brand colour for a
    | branded bar. `public/manifest.webmanifest` cannot follow the scheme, so
    | its `theme_color` and `background_color` must equal `light`, which
    | tests/Feature/PwaTest.php checks. A project sets them in
    | config/project/appearance.php.
    |
    */

    'chrome' => [
        'light' => '#fcfcfc',
        'dark' => '#292929',
    ],

];
