<?php

declare(strict_types=1);

/*
 * This project's route manifest.
 *
 * The foundation's own route files live in routes/foundation/ and are required
 * first. Add a panel by dropping a file in routes/panels/ and requiring it
 * here — no foundation file needs to change.
 */

require __DIR__.'/foundation/public.php';
require __DIR__.'/foundation/shared.php';
require __DIR__.'/foundation/admin.php';

require __DIR__.'/panels/admin.php';
require __DIR__.'/panels/vendor.php';
require __DIR__.'/panels/public.php';
