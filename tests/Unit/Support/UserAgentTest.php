<?php

declare(strict_types=1);

use App\Support\Http\UserAgent;

it('stores nothing for a missing or blank agent', function (?string $agent): void {
    expect(UserAgent::normalise($agent, UserAgent::AUDIT_MAX))->toBeNull();
})->with([
    'missing' => [null],
    'blank' => ['  '],
]);

it('keeps a short agent, without the surrounding space', function (): void {
    expect(UserAgent::normalise('  Moz  ', UserAgent::AUDIT_MAX))->toBe('Moz');
});

it('scrubs bytes that are not UTF-8', function (): void {
    $agent = UserAgent::normalise("\xB1Mozilla", UserAgent::AUDIT_MAX);

    expect($agent)->not->toBeNull()
        ->and(mb_check_encoding((string) $agent, 'UTF-8'))->toBeTrue()
        ->and($agent)->toContain('Mozilla');
});

it('caps an agent that is longer than the column', function (): void {
    $agent = UserAgent::normalise(str_repeat('a', 2000), UserAgent::AUDIT_MAX);

    expect(mb_strlen((string) $agent))->toBe(UserAgent::AUDIT_MAX);
});
