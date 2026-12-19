<?php

declare(strict_types=1);

namespace App\Support\Notifications\Contracts;

use App\Models\NotificationCampaign;

/**
 * A channel that can refuse a campaign when it goes out, because something it
 * depends on changed since the campaign was composed (a cap used up meanwhile).
 */
interface ChecksBeforeSending
{
    /** An operator-facing reason to refuse the send, or null to go ahead. */
    public function refusalFor(NotificationCampaign $campaign): ?string;
}
