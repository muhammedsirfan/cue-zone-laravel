<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\CustomerDevice;
use App\Models\UserDevice;
use App\Support\Fcm\TokenOutcome;
use Illuminate\Notifications\Events\NotificationFailed;
use Kreait\Firebase\Messaging\SendReport;
use NotificationChannels\Fcm\FcmChannel;

/**
 * Retires device tokens Firebase has rejected as permanently dead. Covers the
 * per-user {@see \App\Notifications\PushNotification} path; campaign sends
 * prune inline, since they already hold the full report.
 */
final class PruneFailedFcmToken
{
    public function handle(NotificationFailed $event): void
    {
        if ($event->channel !== FcmChannel::class) {
            return;
        }

        $report = $event->data['report'] ?? null;

        // Only fatal signals retire a device, never a transient quota or outage.
        if (! $report instanceof SendReport || TokenOutcome::classify($report) !== TokenOutcome::Dead) {
            return;
        }

        $token = $report->target()->value();

        if ($token === '') {
            return;
        }

        $reason = 'Firebase reported this token as unregistered or invalid.';

        UserDevice::markFailed([$token], $reason);
        CustomerDevice::markFailed([$token], $reason);
    }
}
