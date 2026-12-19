<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How soon a class of personal data may be removed.
 *
 * The split exists because employment records and operational telemetry are held
 * for completely different reasons. Device fingerprints, IPs and notification
 * bodies serve the running application and stop being needed the moment someone
 * leaves; a name and an address may be under a statutory retention obligation
 * for years afterwards.
 */
enum ErasureTier: string
{
    /** Telemetry and session state. Purged on a timer once the user is deleted. */
    case Operational = 'operational';

    /** Identifying data. Removed only when someone decides retention has expired. */
    case Identity = 'identity';
}
