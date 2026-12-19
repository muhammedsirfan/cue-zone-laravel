<?php

declare(strict_types=1);

namespace App\Support\Notifications\Channels;

use Illuminate\Notifications\Channels\BroadcastChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The live half of an inbox notification, kept off the stored row's critical path.
 *
 * With a sync queue the broadcast runs inline, so an unreachable Reverb would throw
 * inside the campaign chunk's transaction and roll the stored rows back. Deferring to
 * after commit means a rolled-back row is never announced, and a failed announcement
 * never undoes a stored one: the bell's poll is the fallback.
 */
final class InboxBroadcastChannel extends BroadcastChannel
{
    /** @return array<mixed>|null */
    public function send($notifiable, Notification $notification)
    {
        DB::afterCommit(function () use ($notifiable, $notification): void {
            try {
                parent::send($notifiable, $notification);
            } catch (Throwable $e) {
                report($e);
            }
        });

        return null;
    }
}
