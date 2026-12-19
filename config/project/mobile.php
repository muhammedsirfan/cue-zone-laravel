<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Project Customer Data Sources
    |--------------------------------------------------------------------------
    |
    | Appended to `config/mobile.php` `erasers` at boot by
    | App\Support\ProjectConfig, so a project registers its own customer tables
    | for erasure without editing the foundation's file.
    |
    | A source implements App\Contracts\ErasesCustomerData. `customers:erase`
    | runs every one of them, and refuses to start when one does not exist.
    |
    | This is a LIST, so entries append rather than replace.
    |
    */

    'erasers' => [
        //
    ],

    /*
    |--------------------------------------------------------------------------
    | Project Rate Limits
    |--------------------------------------------------------------------------
    |
    | Merged over `config/mobile.php` `rate_limits` at boot by
    | App\Support\ProjectConfig, key by key. Requests per minute:
    |
    |     'public' => 120,    // routes the app calls before it has a token
    |
    */

    'rate_limits' => [
        //
    ],

];
