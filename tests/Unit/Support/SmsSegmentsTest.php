<?php

declare(strict_types=1);

use App\Support\Sms\SmsSegments;

it('counts GSM-7 segments at the 160 and 153 boundaries', function (int $length, int $segments): void {
    expect(SmsSegments::count(str_repeat('a', $length)))->toBe(['encoding' => 'gsm7', 'segments' => $segments]);
})->with([
    'empty' => [0, 1],
    'one full segment' => [160, 1],
    'first overflow' => [161, 2],
    'two full segments' => [306, 2],
    'second overflow' => [307, 3],
]);

it('counts UCS-2 segments at the 70 and 67 boundaries', function (int $length, int $segments): void {
    expect(SmsSegments::count(str_repeat('ب', $length)))->toBe(['encoding' => 'ucs2', 'segments' => $segments]);
})->with([
    'one full segment' => [70, 1],
    'first overflow' => [71, 2],
    'two full segments' => [134, 2],
    'second overflow' => [135, 3],
]);

it('counts GSM extension characters as two', function (): void {
    expect(SmsSegments::count(str_repeat('€', 80)))->toBe(['encoding' => 'gsm7', 'segments' => 1])
        ->and(SmsSegments::count(str_repeat('€', 81)))->toBe(['encoding' => 'gsm7', 'segments' => 2])
        ->and(SmsSegments::count(str_repeat('a', 159).'€'))->toBe(['encoding' => 'gsm7', 'segments' => 2]);
});

it('switches the whole message to UCS-2 on one non-GSM character', function (): void {
    expect(SmsSegments::count(str_repeat('a', 69).'ب'))->toBe(['encoding' => 'ucs2', 'segments' => 1])
        ->and(SmsSegments::count(str_repeat('a', 70).'ب'))->toBe(['encoding' => 'ucs2', 'segments' => 2]);
});

it('counts an emoji outside the BMP as two UTF-16 units', function (): void {
    expect(SmsSegments::count(str_repeat('a', 69).'😀'))->toBe(['encoding' => 'ucs2', 'segments' => 2]);
});

it('treats invalid UTF-8 as not GSM-7', function (): void {
    expect(SmsSegments::isGsm7("ab\xC3"))->toBeFalse();
});

it('never splits an escape pair across segments', function (): void {
    expect(SmsSegments::count(str_repeat('a', 152).'€'.str_repeat('a', 152)))->toBe(['encoding' => 'gsm7', 'segments' => 3])
        ->and(SmsSegments::count(str_repeat('a', 152).'€'.str_repeat('a', 151)))->toBe(['encoding' => 'gsm7', 'segments' => 2]);
});

it('never splits a surrogate pair across segments', function (): void {
    expect(SmsSegments::count(str_repeat('ب', 66).'😀'.str_repeat('ب', 65)))->toBe(['encoding' => 'ucs2', 'segments' => 2])
        ->and(SmsSegments::count(str_repeat('ب', 66).'😀'.str_repeat('ب', 66)))->toBe(['encoding' => 'ucs2', 'segments' => 3]);
});
