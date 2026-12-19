<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\UserDevice;
use App\Support\DataTable\Filters\DateRangeFilter;
use App\Support\ViewerTimezone;

/** Puts the viewer-timezone cookie on the current request. */
function viewingFrom(string $zone): void
{
    request()->cookies->set(ViewerTimezone::COOKIE, $zone);
}

describe('ViewerTimezone', function (): void {
    it('reads the zone the browser reported', function (): void {
        viewingFrom('Asia/Kolkata');

        expect(ViewerTimezone::name())->toBe('Asia/Kolkata')
            ->and(ViewerTimezone::offset())->toBe('+05:30');
    });

    it('falls back to the app zone when no cookie is set', function (): void {
        expect(ViewerTimezone::name())->toBe(config('app.timezone'));
    });

    it('ignores a cookie that is not a real zone', function (): void {
        // The cookie is attacker-controlled and ends up in a SQL bind.
        viewingFrom('Mars/Olympus_Mons');

        expect(ViewerTimezone::name())->toBe(config('app.timezone'));
    });

    it('ignores an injection attempt in the cookie', function (): void {
        viewingFrom("'; DROP TABLE users; --");

        expect(ViewerTimezone::name())->toBe(config('app.timezone'));
    });

    it('reports a negative offset correctly', function (): void {
        viewingFrom('America/New_York');

        expect(ViewerTimezone::offset())->toMatch('/^-0[45]:00$/');
    });
});

describe('DateRangeFilter', function (): void {
    it('bounds a single day on the viewer\'s midnight, not UTC', function (): void {
        viewingFrom('Asia/Kolkata');

        $query = User::query();
        (new DateRangeFilter)($query, '2026-09-07', 'created_at');

        // 7 Sep in +05:30 runs from 6 Sep 18:30 UTC to 7 Sep 18:30 UTC.
        expect($query->toRawSql())
            ->toContain("'2026-09-06 18:30:00'")
            ->toContain("'2026-09-07 18:30:00'");
    });

    it('matches a row that falls on the viewer\'s day but not the UTC one', function (): void {
        viewingFrom('Asia/Kolkata');

        // 19:00 UTC on the 6th is 00:30 on the 7th in Kolkata.
        $row = User::factory()->create(['created_at' => '2026-09-06 19:00:00']);

        $query = User::query();
        (new DateRangeFilter)($query, '2026-09-07', 'created_at');

        expect($query->pluck('id'))->toContain($row->id);
    });

    it('excludes a row that is only the same day in UTC', function (): void {
        viewingFrom('Asia/Kolkata');

        // 02:00 UTC on the 7th is still 07:30 on the 7th in Kolkata — included.
        // 19:00 UTC on the 7th is already the 8th there — excluded.
        $nextDayThere = User::factory()->create(['created_at' => '2026-09-07 19:00:00']);

        $query = User::query();
        (new DateRangeFilter)($query, '2026-09-07', 'created_at');

        expect($query->pluck('id'))->not->toContain($nextDayThere->id);
    });

    it('falls back to UTC days when the viewer has no zone', function (): void {
        $query = User::query();
        (new DateRangeFilter)($query, '2026-09-07', 'created_at');

        expect($query->toRawSql())
            ->toContain("'2026-09-07 00:00:00'")
            ->toContain("'2026-09-08 00:00:00'");
    });
});

describe('User::timezone', function (): void {
    it('uses the zone of the most recently used device', function (): void {
        $user = User::factory()->create();

        UserDevice::factory()->create([
            'user_id' => $user->id,
            'timezone' => 'Europe/Paris',
            'last_used_at' => now()->subDay(),
        ]);
        UserDevice::factory()->create([
            'user_id' => $user->id,
            'timezone' => 'Asia/Tokyo',
            'last_used_at' => now(),
        ]);

        expect($user->timezone())->toBe('Asia/Tokyo');
    });

    it('falls back to the app zone for a user with no device', function (): void {
        expect(User::factory()->create()->timezone())->toBe(config('app.timezone'));
    });

    it('rejects a zone a device reported that is not real', function (): void {
        $user = User::factory()->create();
        UserDevice::factory()->create([
            'user_id' => $user->id,
            'timezone' => 'Not/AZone',
            'last_used_at' => now(),
        ]);

        // A client can send anything; it must never reach a formatter.
        expect($user->timezone())->toBe(config('app.timezone'));
    });
});
