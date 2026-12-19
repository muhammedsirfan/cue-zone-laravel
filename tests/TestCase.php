<?php

declare(strict_types=1);

namespace Tests;

use App\Support\Panels;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Guard the database and register the fixture migrations before RefreshDatabase migrates.
     *
     * This is the last hook that runs before `setUpTraits()`, where
     * RefreshDatabase performs the suite's one `migrate:fresh`. Both jobs have
     * to happen here: a guard in `setUp()` after `parent::setUp()` fires only
     * once the wipe is done, and a migration path added later is never run.
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        Panels::registerForTests();

        $this->ensureTestDatabase();

        $this->app->make('migrator')->path(__DIR__.'/Fixtures/migrations');
    }

    /**
     * Refuse to run against anything but a dedicated test database.
     *
     * If `.env.testing` is ever missing or misconfigured, Laravel falls back to
     * `.env` and the `migrate:fresh` would land on the development database
     * instead. The name check is cheap insurance against losing local data.
     *
     * `--parallel` switches each process to its `_test_{token}` copy only after
     * this check, so the name seen here is always the base one from env.
     */
    private function ensureTestDatabase(): void
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');

        if (preg_match('/_test$/', $database) !== 1) {
            throw new RuntimeException(
                "Refusing to run tests against database [{$database}]: the name must end in `_test`. ".
                'Check that .env.testing exists and sets DB_DATABASE.'
            );
        }
    }
}
