<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Project Export Definitions
    |--------------------------------------------------------------------------
    |
    | Appended to `config/exports.php` `definitions` at boot by
    | App\Support\ProjectConfig, so a project makes its own tables exportable in
    | the background without editing the foundation's file. Each entry is an
    | App\Contracts\QueuedExport class name. A definition declares the
    | panels allowed to run it (`panels()`) and whether only main users may
    | (`mainUserOnly()`): mirror the table's route group, because a permission
    | alone can be delegated to a panel that never shows the table.
    |
    */

    'definitions' => [
        //
    ],

];
