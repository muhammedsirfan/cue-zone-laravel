<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Default page size
    |--------------------------------------------------------------------------
    |
    | The number of rows a data table shows per page when the request does not
    | specify a whitelisted `perPage`. Shared with the frontend so the client
    | and server agree on the default.
    |
    */
    'default_per_page' => 10,

    /*
    |--------------------------------------------------------------------------
    | Allowed page sizes
    |--------------------------------------------------------------------------
    |
    | Selectable page sizes. Any `perPage` outside this list falls back to the
    | default above, which blocks abuse like `?perPage=999999`.
    |
    */
    'per_page_options' => [10, 20, 30, 40, 50, 100],
];
