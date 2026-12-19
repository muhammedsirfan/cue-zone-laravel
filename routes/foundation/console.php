<?php

declare(strict_types=1);

use App\Enums\BackupFrequency;
use App\Models\BackupSetting;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Prune Telescope entries so the database does not grow unbounded on the server.
Schedule::command('telescope:prune', ['--hours' => config('telescope.prune_hours')])
    ->daily()->onOneServer();

// Wipe orphaned direct-upload temp files (uploads never linked to a record).
Schedule::command('app:prune-temporary-files')->daily()->onOneServer();
Schedule::command('uploads:prune-api')->daily()->onOneServer();

Schedule::command('model:prune', ['--model' => [App\Models\Draft::class, App\Models\DataExport::class]])->dailyAt('03:15')->onOneServer();

// Hand scheduled push campaigns to the queue as their send time arrives.
Schedule::command('push:dispatch-due')->everyMinute()->withoutOverlapping()->onOneServer();

// Drop devices whose registration token has gone stale (already undeliverable).
Schedule::command('push:prune-devices')->dailyAt('03:30')->onOneServer();

// Trim the audit trail to its retention window (config/audit.php `retention`).
// It is the app's longest-lived table and nothing else cleans it up.
Schedule::command('audits:prune')->dailyAt('03:45')->onOneServer();

// The queue tables grow unbounded otherwise, and both hold longText columns.
Schedule::command('queue:prune-failed', ['--hours' => 168])->daily()->onOneServer();
Schedule::command('queue:prune-batches')->daily()->onOneServer();

// `password_reset_tokens` is keyed BY the email address, so a spent row is pure
// personal data. The token stops working after 60 minutes; nothing removed the row.
Schedule::command('auth:clear-resets')->hourly()->onOneServer();

// Sanctum only rejects an expired token at request time — the row itself stays
// until something deletes it. Replaces `sanctum:prune-expired`, which knows nothing of idle expiry.
Schedule::command('tokens:prune')->daily()->onOneServer();

// Codes only need to outlive the send caps, whose longest window is the display day.
Schedule::command('otp:prune')->dailyAt('04:20')->onOneServer();

// Retention that DELETES personal data on a timer, and so is policy rather than
// hygiene: how long you may keep someone's data is a legal judgement, not a
// default a template gets to pick. Dormant until `privacy.enabled`; the prunes
// above stay on because they only bound table growth.
if (config('privacy.enabled')) {
    // The in-app inbox holds message bodies addressed to a named user and was the
    // one notification record with no retention at all.
    Schedule::command('notifications:prune')->dailyAt('04:00')->onOneServer();

    // Access-request responses are a complete copy of one person's data sitting on
    // disk. They answer a request; once delivered they have no further purpose.
    Schedule::command('privacy:prune-exports')->dailyAt('04:05')->onOneServer();

    // Tier-one retention: a deleted user's devices, sessions and notifications are
    // operational telemetry with no employment-record value. Identity erasure is
    // NOT scheduled — a name may be under a retention obligation only a person can
    // judge, so that stays `app:erase-user`.
    Schedule::command('app:purge-stale-users')->dailyAt('04:15')->onOneServer();
}

// Scheduled database + file backups (spatie/laravel-backup). The cadence is
// UI-managed via Settings › Backups (App\Models\BackupSetting); retention
// (keep_days) is applied to `backup:clean` in FoundationServiceProvider. Guarded so
// artisan still runs before the table exists (fresh install / migrate).
if (BackupSetting::isConfigured()) {
    // `first()`, not `current()`: the latter is a firstOrCreate, so registering
    // the schedule used to write a settings row (and an audit for it) on every
    // console boot. No row simply means no backup schedule yet.
    $backup = BackupSetting::query()->first();

    if ($backup?->enabled) {
        $time = $backup->time ?: '02:00';
        $run = Schedule::command('backup:run', ['--isolated' => true])->withoutOverlapping()->onOneServer();

        match ($backup->frequency) {
            BackupFrequency::Weekly => $run->weeklyOn($backup->day_of_week ?? 0, $time),
            BackupFrequency::Monthly => $run->monthlyOn($backup->day_of_month ?? 1, $time),
            default => $run->dailyAt($time),
        };

        Schedule::command('backup:clean')->daily()->onOneServer();

        Schedule::command('backup:monitor')->daily()->onOneServer();
    }
}
