<?php

declare(strict_types=1);

use App\Support\Exports\Definitions\AuditsExport;
use App\Support\Exports\Definitions\UsersExport;

return [

    /*
    |--------------------------------------------------------------------------
    | Queued Export Definitions
    |--------------------------------------------------------------------------
    |
    | Tables that can be exported in the background, as App\Contracts\QueuedExport
    | class names. A project adds its own in `config/project/exports.php`, which
    | is appended at boot by App\Support\ProjectConfig.
    |
    */

    'definitions' => [
        AuditsExport::class,
        UsersExport::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    |
    | `queue_threshold` is the row count above which a table export is queued
    | instead of streamed. `max_open` caps queued and running exports per user; a
    | run that has not moved for `stale_minutes` stops counting against it.
    | A file is deleted `ttl_days` after it is built.
    |
    */

    'queue_threshold' => (int) env('EXPORTS_QUEUE_THRESHOLD', 1000),
    'max_open' => (int) env('EXPORTS_MAX_OPEN', 3),
    'stale_minutes' => 120,
    'ttl_days' => (int) env('EXPORTS_TTL_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | A private disk. Files are never reachable by URL; the download action
    | streams them after checking the owner.
    |
    */

    'disk' => env('EXPORTS_DISK', 'local'),
    'directory' => 'data-exports',

];
