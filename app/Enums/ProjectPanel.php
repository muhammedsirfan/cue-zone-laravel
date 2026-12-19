<?php

declare(strict_types=1);

namespace App\Enums;

use App\Contracts\Panel;
use App\Enums\Concerns\RoutesPanel;

/**
 * Panels this project defines, beyond the admin surface the foundation ships.
 *
 * Adding one needs a matching {@see ProjectRole}, a route file at
 * `routes/panels/<panel>.php` declaring `<panel>.dashboard`, and an entry in
 * `resources/js/config/panels.ts`. A panel that signs in another way overrides
 * `loginMethod()` (and `loginRoute()` for a login page of its own); the trait
 * defaults to the password form at `login`.
 */
enum ProjectPanel: string implements Panel
{
    use RoutesPanel;

    /** The Vendor App: a service centre's own workspace (SRS Sections 5–7). */
    case Vendor = 'vendor';
}
