<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

/*
 * A checkout can test against its own database: `composer test:db:local` writes the
 * untracked `.env.testing.local`, and loading it here, before the app boots, makes it
 * win over `.env.testing`. Dotenv never overwrites a variable that is already set, so a
 * variable exported in the shell still wins over both.
 */
if (is_file(__DIR__.'/../.env.testing.local')) {
    Dotenv\Dotenv::createImmutable(dirname(__DIR__), '.env.testing.local')->load();
}
