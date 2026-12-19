<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Project Upload Types
    |--------------------------------------------------------------------------
    |
    | Merged over `config/uploads.php` `types` at boot by
    | App\Support\ProjectConfig, so a project declares its own upload contexts
    | without editing the foundation's file. Same keys as a foundation type;
    | see the comments there for what each one does.
    |
    | A key repeated from the foundation replaces it wholesale.
    |
    */

    'types' => [
        // Photos of an item on a ticket. Always promoted to the private disk.
        'ticket_photo' => [
            'rules' => ['file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
            'extensions' => ['jpeg', 'jpg', 'png', 'webp'],
            'dimensions' => ['max_width' => 8000, 'max_height' => 8000],
            'max_width' => 1600,
            'max_height' => 1600,
            'optimize' => true,
        ],

        // The vendor's shop logo, shown on tickets, labels and the status page.
        'vendor_logo' => [
            'rules' => ['file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
            'extensions' => ['jpeg', 'jpg', 'png', 'webp'],
            'dimensions' => ['max_width' => 4000, 'max_height' => 4000],
            'max_width' => 600,
            'max_height' => 600,
            'optimize' => true,
        ],
    ],

];
