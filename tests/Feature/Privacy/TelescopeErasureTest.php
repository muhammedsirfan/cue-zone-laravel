<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Privacy\UserEraser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Telescope\Telescope;

// Telescope records the SQL and payloads of ordinary requests, so an erased
// user's name and address survived there until the 48-hour prune caught up.
// Entries are inserted directly rather than provoked, so the test does not
// depend on what the local watcher configuration happens to record.

/** A Telescope entry whose content quotes the given text. */
function telescopeEntry(string $content): string
{
    $uuid = Str::uuid()->toString();

    DB::table('telescope_entries')->insert([
        'uuid' => $uuid,
        'batch_id' => Str::uuid()->toString(),
        'type' => 'query',
        'content' => json_encode(['sql' => "select * from users where email = '{$content}'"]),
        'created_at' => now(),
    ]);

    return $uuid;
}

it('removes telescope entries naming the erased user', function (): void {
    $user = User::factory()->create(['email' => 'leaver@example.com', 'name' => 'Leaver Person']);

    $mine = telescopeEntry('leaver@example.com');
    $byName = telescopeEntry('Leaver Person');

    app(UserEraser::class)->erase($user);

    expect(DB::table('telescope_entries')->where('uuid', $mine)->exists())->toBeFalse()
        ->and(DB::table('telescope_entries')->where('uuid', $byName)->exists())->toBeFalse();
});

it('leaves another persons telescope entries alone', function (): void {
    $user = User::factory()->create(['email' => 'leaver@example.com']);
    User::factory()->create(['email' => 'colleague@example.com']);

    $theirs = telescopeEntry('colleague@example.com');

    app(UserEraser::class)->erase($user);

    expect(DB::table('telescope_entries')->where('uuid', $theirs)->exists())->toBeTrue();
});

it('does not record the erasure it is performing', function (): void {
    $user = User::factory()->create(['email' => 'leaver@example.com']);

    // Observed from INSIDE the erasure, via a source that runs partway through
    // it. Telescope is disabled in the test environment, so counting entries
    // proves nothing; the flag does. Without the withoutRecording wrapper the
    // eraser's own DELETE and UPDATE write the address back into
    // `telescope_entries` after the purge has already removed it.
    RecordingProbe::$recordingDuringErasure = null;

    config()->set('privacy.sources', [...config('privacy.sources'), RecordingProbe::class]);

    // Telescope is disabled in the test environment, so the flag is false either
    // way unless recording is switched on first. With it on, the probe sees
    // false only because the eraser wrapped itself.
    Telescope::startRecording();

    try {
        app(UserEraser::class)->erase($user);
    } finally {
        Telescope::stopRecording();
    }

    expect(RecordingProbe::$recordingDuringErasure)->toBeFalse();
});

final class RecordingProbe implements App\Contracts\ErasesPersonalData
{
    public static ?bool $recordingDuringErasure = null;

    public static function personalDataLabel(): string
    {
        return 'recording_probe';
    }

    public static function erasureTier(): App\Enums\ErasureTier
    {
        return App\Enums\ErasureTier::Identity;
    }

    public static function countPersonalData(App\Contracts\PersonalDataSubject $subject): int
    {
        return 0;
    }

    public static function erasePersonalData(App\Contracts\PersonalDataSubject $subject): int
    {
        self::$recordingDuringErasure = Telescope::isRecording();

        return 0;
    }
}
