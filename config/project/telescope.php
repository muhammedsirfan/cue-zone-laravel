<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Project Hidden Request and Response Details
    |--------------------------------------------------------------------------
    |
    | Appended to `telescope.hidden` in `config/telescope.php` at boot by
    | App\Support\ProjectConfig, so a project masks the request and response fields
    | only it knows are sensitive without editing the foundation's file. Telescope
    | already hides passwords, tokens and the authorization and cookie headers.
    |
    |     'parameters' => ['national_id', 'staff_note'],
    |     'headers' => ['x-api-key'],
    |     'response' => ['data.api_key'],
    |
    */

    'hidden' => [

        'parameters' => [
            //
        ],

        'headers' => [
            //
        ],

        'response' => [
            //
        ],

    ],

];
