<?php

declare(strict_types=1);

use App\Support\Direction;

it('reads right to left languages from the base subtag', function (string $locale): void {
    expect(Direction::of($locale))->toBe('rtl');
})->with(['ar', 'ar-SA', 'ar_EG', 'he', 'fa', 'ur', 'ckb']);

it('reads every other locale as left to right', function (string $locale): void {
    expect(Direction::of($locale))->toBe('ltr');
})->with(['en', 'en-US', 'fr', '']);
