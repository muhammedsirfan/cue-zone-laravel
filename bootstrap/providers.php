<?php

declare(strict_types=1);

/*
 * This project's providers. The foundation registers its own
 * (App\Providers\FoundationServiceProvider) in bootstrap/app.php, so this list
 * stays yours.
 */

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\TelescopeServiceProvider::class,
];
