<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * A source holding state outside the database — bytes on a disk, a subscription
 * at a third party.
 *
 * Runs BEFORE the erasure transaction, for two reasons. Neither a file delete nor
 * a remote API call can be rolled back, so a failure afterwards leaves rows
 * pointing at state that is already gone — which every read path guards against,
 * whereas the opposite order strands the state itself, and that state IS the
 * personal data. And an HTTP call inside a transaction holds it open for the
 * round trip, so a slow third party becomes a database problem.
 */
interface PurgesExternalState
{
    /** @return int Items removed, for the erasure receipt. */
    public static function purgeExternalState(PersonalDataSubject $subject): int;
}
