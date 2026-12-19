<?php

declare(strict_types=1);

use App\Support\Foundation\LocalTestDatabase;

it('names the database after the checkout directory', function (string $directory, string $expected): void {
    expect(LocalTestDatabase::nameFor($directory))->toBe($expected);
})->with([
    'plain' => ['/work/laravel-foundation', 'laravel_foundation_test'],
    'worktree suffix' => ['/work/wt/Feat Tooling.2', 'feat_tooling_2_test'],
    'trailing slash' => ['/work/app/', 'app_test'],
    'already suffixed' => ['/work/shop_test', 'shop_test'],
]);

it('keeps the name inside the 64 character limit and ending in _test', function (): void {
    $name = LocalTestDatabase::nameFor('/work/'.str_repeat('long-checkout-', 10));

    expect(mb_strlen($name))->toBeLessThanOrEqual(64)->and($name)->toEndWith('_test');
});

it('falls back to a fixed name when the directory has no usable characters', function (): void {
    expect(LocalTestDatabase::nameFor('/work/---'))->toBe('checkout_test');
});

it('writes and reads back the local env file', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($path, LocalTestDatabase::fileContents('shop_test'));

    expect(LocalTestDatabase::fromFile($path))->toBe('shop_test')
        ->and(file_get_contents($path))->toContain('DB_DATABASE=shop_test');

    Illuminate\Support\Facades\File::delete($path);
});

it('reads nothing from a missing file or one without DB_DATABASE', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($path, "APP_NAME=x\n");

    expect(LocalTestDatabase::fromFile($path.'.missing'))->toBeNull()
        ->and(LocalTestDatabase::fromFile($path))->toBeNull();

    Illuminate\Support\Facades\File::delete($path);
});

it('refuses a database name that does not end in _test', function (): void {
    expect(fn () => LocalTestDatabase::assertTestName('shop'))->toThrow(RuntimeException::class);
    expect(fn () => LocalTestDatabase::assertTestName('shop_test'))->not->toThrow(RuntimeException::class);
});
