<?php

declare(strict_types=1);

use App\Support\Audit\CommandSafeUrlResolver;

it('masks a secret query key whatever its form', function (string $url, string $secret): void {
    $masked = CommandSafeUrlResolver::maskQuery($url, ['token', 'signature']);

    expect($masked)->not->toContain($secret)
        ->and($masked)->toContain('keep=1')
        ->and($masked)->toStartWith('/x?');
})->with([
    'percent-encoded key' => ['/x?pass%77ord=hunter2&keep=1', 'hunter2'],
    'array key' => ['/x?password[]=hunter2&keep=1', 'hunter2'],
    'upper case' => ['/x?PASSWORD=hunter2&keep=1', 'hunter2'],
    'current_password' => ['/x?current_password=hunter2&keep=1', 'hunter2'],
    'token' => ['/x?token=hunter2&keep=1', 'hunter2'],
    'signature' => ['/x?signature=hunter2&keep=1', 'hunter2'],
]);

it('leaves a url without a secret key byte-identical', function (string $url): void {
    expect(CommandSafeUrlResolver::maskQuery($url, ['token']))->toBe($url);
})->with([
    'plain' => ['https://app.test/a/b?x=1&y=a%20b'],
    'no query' => ['https://app.test/a/b'],
    'array and spaces' => ['https://app.test/a?tags[]=1&tags[]=2&q=a+b'],
    'secret word only in a value' => ['https://app.test/a?note=password'],
]);

it('keeps the other query values when masking', function (): void {
    expect(CommandSafeUrlResolver::maskQuery('https://app.test/a?keep=1&Password=x'))
        ->toStartWith('https://app.test/a?')
        ->toContain('keep=1')
        ->not->toContain('=x');
});
