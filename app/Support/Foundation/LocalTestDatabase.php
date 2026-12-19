<?php

declare(strict_types=1);

namespace App\Support\Foundation;

use RuntimeException;

/**
 * The per-checkout test database named in the untracked `.env.testing.local`.
 *
 * `tests/bootstrap.php` loads that file over `.env.testing`, so a checkout or git
 * worktree can test against its own database instead of sharing one with every
 * other run. Plain static helpers because `create-test-database.php` calls them
 * before the app boots.
 */
final class LocalTestDatabase
{
    public const string FILE = '.env.testing.local';

    private const string SUFFIX = '_test';

    private const int MAX_LENGTH = 64;

    public static function nameFor(string $checkoutPath): string
    {
        $slug = mb_trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(basename(mb_rtrim($checkoutPath, '/\\')))), '_');
        $slug = preg_replace('/_test$/', '', $slug) ?? $slug;
        $slug = mb_trim(mb_substr($slug, 0, self::MAX_LENGTH - mb_strlen(self::SUFFIX)), '_');

        return ($slug === '' ? 'checkout' : $slug).self::SUFFIX;
    }

    public static function fileContents(string $database): string
    {
        self::assertTestName($database);

        return <<<ENV
        # This checkout's own test database. Untracked: loaded over `.env.testing` by
        # tests/bootstrap.php. Written by `composer test:db:local`.
        DB_DATABASE={$database}

        ENV;
    }

    public static function fromFile(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        return preg_match('/^DB_DATABASE=(\S+)\s*$/m', (string) file_get_contents($path), $match) === 1 ? $match[1] : null;
    }

    public static function assertTestName(string $database): void
    {
        if (! str_ends_with($database, self::SUFFIX)) {
            throw new RuntimeException("Refusing [{$database}]: the test database name must end in `_test`.");
        }
    }
}
