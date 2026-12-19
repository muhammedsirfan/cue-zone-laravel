<?php

declare(strict_types=1);

use App\Support\Search\Sources\RolesSearchSource;
use App\Support\Search\Sources\UsersSearchSource;

return [

    /*
    |--------------------------------------------------------------------------
    | Search Sources
    |--------------------------------------------------------------------------
    |
    | Record types the command palette searches, as App\Contracts\SearchSource
    | class names resolved through the container. A project adds its own in
    | `config/project/search.php`, which is appended at boot by
    | App\Support\ProjectConfig.
    |
    */

    'sources' => [
        UsersSearchSource::class,
        RolesSearchSource::class,
    ],

];
