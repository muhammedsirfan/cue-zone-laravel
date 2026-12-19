<?php

declare(strict_types=1);

namespace App\Support\Fcm;

use App\Models\CustomerDevice;
use App\Models\UserDevice;
use App\Rules\FcmDeviceToken;
use Kreait\Firebase\Exception\Messaging\InvalidArgument;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\SenderIdMismatch;
use Kreait\Firebase\Messaging\SendReport;

/**
 * What a single per-token send result means for the device behind it.
 */
enum TokenOutcome
{
    case Delivered;

    /** The token is permanently dead — stop sending to it. */
    case Dead;

    /** A transient failure (quota, outage, network). The device is fine. */
    case Retryable;

    /**
     * Classified by exception class, not by `MulticastSendReport::invalidTokens()`
     * — that matches a regex against the error message, so a reworded message
     * or an outage could have us delete live devices.
     */
    public static function classify(SendReport $report): self
    {
        if ($report->isSuccess()) {
            return self::Delivered;
        }

        return match (true) {
            // An FID FCM calls invalid may be a live device it does not accept in
            // this position yet, so it is kept until it has gone unrefreshed.
            $report->error() instanceof InvalidArgument
                && FcmDeviceToken::isInstallationId($report->target()->value()) => self::rejectedInstallationId($report->target()->value()),

            // Unregistered, uninstalled, wrong project, or malformed.
            $report->error() instanceof NotFound,
            $report->error() instanceof SenderIdMismatch,
            $report->error() instanceof InvalidArgument => self::Dead,

            // Quota, outage, network, auth — never the device's fault.
            default => self::Retryable,
        };
    }

    /**
     * The 22-character shape is all that registration can check, so a made-up
     * ID passes it. A real device re-registers and refreshes `token_refreshed_at`;
     * one that FCM rejects and that stays silent for `push.invalid_installation_id_days`
     * is retired.
     */
    private static function rejectedInstallationId(string $installationId): self
    {
        $hash = UserDevice::hashToken($installationId);
        $cutoff = now()->subDays(max(1, (int) config('push.invalid_installation_id_days', 7)));

        $refreshed = UserDevice::query()->where('token_hash', $hash)->where('token_refreshed_at', '>=', $cutoff)->exists()
            || CustomerDevice::query()->where('token_hash', $hash)->where('token_refreshed_at', '>=', $cutoff)->exists();

        return $refreshed ? self::Retryable : self::Dead;
    }
}
