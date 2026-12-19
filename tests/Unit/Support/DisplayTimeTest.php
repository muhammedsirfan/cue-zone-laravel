<?php

declare(strict_types=1);

use App\Providers\FoundationServiceProvider;
use App\Support\DisplayTime;
use App\Support\ViewerTimezone;
use Carbon\CarbonImmutable;

it('defaults to the application time zone', function (): void {
    config(['app.display_timezone' => null]);

    expect(DisplayTime::zone()->getName())->toBe(config('app.timezone'));
});

it('uses the configured display zone', function (): void {
    config(['app.display_timezone' => 'Asia/Kolkata']);

    expect(DisplayTime::zone()->getName())->toBe('Asia/Kolkata')
        ->and(DisplayTime::now()->format('P'))->toBe('+05:30');
});

it('refuses an invalid zone with a message naming the setting', function (): void {
    config(['app.display_timezone' => 'Mars/Olympus_Mons']);

    DisplayTime::zone();
})->throws(InvalidArgumentException::class, 'APP_DISPLAY_TIMEZONE');

it('refuses an invalid zone when the application boots', function (): void {
    config(['app.display_timezone' => 'Mars/Olympus_Mons']);

    new FoundationServiceProvider(app())->boot();
})->throws(InvalidArgumentException::class, 'APP_DISPLAY_TIMEZONE');

it('converts an instant without moving it or mutating the original', function (): void {
    config(['app.display_timezone' => 'Asia/Kolkata']);
    $utc = CarbonImmutable::parse('2026-01-01 20:00:00', 'UTC');

    $local = DisplayTime::local($utc);

    expect($local->format('Y-m-d H:i P'))->toBe('2026-01-02 01:30 +05:30')
        ->and($local->equalTo($utc))->toBeTrue()
        ->and($utc->timezoneName)->toBe('UTC');
});

it('formats an ISO string in the display zone and passes null through', function (): void {
    config(['app.display_timezone' => 'Asia/Kolkata']);

    expect(DisplayTime::iso(CarbonImmutable::parse('2026-01-01 20:00:00', 'UTC')))->toBe('2026-01-02T01:30:00+05:30')
        ->and(DisplayTime::iso(null))->toBeNull();
});

it('starts the day on the display zone boundary', function (): void {
    config(['app.display_timezone' => 'Asia/Kolkata']);

    $start = DisplayTime::startOfDay(CarbonImmutable::parse('2026-01-01 20:00:00', 'UTC'));

    expect($start->format('Y-m-d H:i P'))->toBe('2026-01-02 00:00 +05:30')
        ->and($start->utc()->format('Y-m-d H:i'))->toBe('2026-01-01 18:30');
});

it('is the viewer fallback, and a valid cookie still wins', function (): void {
    config(['app.display_timezone' => 'Asia/Kolkata']);

    expect(ViewerTimezone::name())->toBe('Asia/Kolkata');

    request()->cookies->set(ViewerTimezone::COOKIE, 'America/New_York');
    expect(ViewerTimezone::name())->toBe('America/New_York');

    request()->cookies->set(ViewerTimezone::COOKIE, 'Mars/Olympus_Mons');
    expect(ViewerTimezone::name())->toBe('Asia/Kolkata');
});

it('gives a user with no device zone the display zone', function (): void {
    config(['app.display_timezone' => 'Asia/Kolkata']);

    expect(App\Models\User::factory()->make()->timezone())->toBe('Asia/Kolkata');
});
