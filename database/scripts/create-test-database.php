<?php

declare(strict_types=1);

/**
 * Creates the database the test suite runs against (MySQL for QUE ZONE).
 *
 * The suite uses a real MySQL database rather than SQLite so it exercises the
 * same engine as production. Connection details come from `.env.testing`, with
 * `.env.testing.local` laid over it when this checkout has its own database.
 *
 * Run via `composer test:db` (and automatically as part of `composer test`).
 * `--local[=name]` first writes `.env.testing.local` for this checkout, named
 * after its directory unless a name is given; `composer test:db:local` does it.
 */

use App\Support\Foundation\LocalTestDatabase;

require __DIR__.'/../../vendor/autoload.php';

$root = dirname(__DIR__, 2);
$localFile = $root.'/'.LocalTestDatabase::FILE;

if (! file_exists($root.'/.env.testing')) {
    fwrite(STDERR, "Missing .env.testing — cannot determine the test database.\n");

    exit(1);
}

foreach (array_slice($argv, 1) as $argument) {
    if ($argument !== '--local' && ! str_starts_with($argument, '--local=')) {
        continue;
    }

    $name = mb_substr($argument, 8) ?: LocalTestDatabase::fromFile($localFile) ?: LocalTestDatabase::nameFor($root);

    try {
        file_put_contents($localFile, LocalTestDatabase::fileContents($name));
    } catch (RuntimeException $exception) {
        fwrite(STDERR, $exception->getMessage()."\n");

        exit(1);
    }

    echo 'Wrote '.LocalTestDatabase::FILE." for `{$name}`.\n";
}

$env = Dotenv\Dotenv::createArrayBacked($root, '.env.testing')->load();

if (is_file($localFile)) {
    $env = [...$env, ...Dotenv\Dotenv::createArrayBacked($root, LocalTestDatabase::FILE)->load()];
}

$database = $env['DB_DATABASE'] ?? '';

if (! str_ends_with($database, '_test')) {
    fwrite(STDERR, "Refusing to create [{$database}]: the test database name must end in `_test`.\n");

    exit(1);
}

$driver = $env['DB_CONNECTION'] ?? 'mysql';

try {
    if ($driver === 'pgsql') {
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=postgres', $env['DB_HOST'] ?? '127.0.0.1', $env['DB_PORT'] ?? '5432');
        $connection = new PDO($dsn, $env['DB_USERNAME'] ?? 'postgres', $env['DB_PASSWORD'] ?? '');
        $exists = $connection->prepare('select 1 from pg_database where datname = ?');
        $exists->execute([$database]);

        if ($exists->fetchColumn() === false) {
            $connection->exec(sprintf('CREATE DATABASE "%s"', $database));
        }
    } else {
        $dsn = sprintf('mysql:host=%s;port=%s', $env['DB_HOST'] ?? '127.0.0.1', $env['DB_PORT'] ?? '3306');
        $connection = new PDO($dsn, $env['DB_USERNAME'] ?? 'root', $env['DB_PASSWORD'] ?? '');
        $connection->exec(
            sprintf('CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $database)
        );
    }
} catch (PDOException $exception) {
    fwrite(STDERR, "Could not reach the database server: {$exception->getMessage()}\n");

    exit(1);
}

echo "Test database `{$database}` is ready.\n";
