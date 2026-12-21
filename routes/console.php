<?php

declare(strict_types=1);

/*
 * This project's scheduled commands. The foundation's own schedule (pruning,
 * push dispatch, backups) lives in routes/foundation/console.php.
 */

require __DIR__.'/foundation/console.php';

// QUE ZONE billing: vendor status (due soon, overdue, suspended) and reminders.
Illuminate\Support\Facades\Schedule::command('vendors:check-subscriptions')->dailyAt('01:00')->withoutOverlapping()->onOneServer();

Illuminate\Support\Facades\Schedule::call([App\Support\Billing\VoiceWallet::class, 'expire'])
    ->name('voice:expire-calls')->everyMinute()->withoutOverlapping()->onOneServer();
