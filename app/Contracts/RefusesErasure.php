<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Support\Privacy\ErasureRefusal;
use Illuminate\Database\Eloquent\Model;

/**
 * A source that can say no to an erasure.
 *
 * Asked before anything is purged, and in a dry run, so a refusal never leaves a
 * half-erased subject: a retention duty, an open dispute or an unsettled balance
 * is a reason to keep the identity, and external state cannot be put back once
 * {@see PurgesExternalState} has run.
 *
 * Registered where the source already is: `privacy.sources` for a staff user,
 * `mobile.erasers` for a customer. Return null to allow.
 */
interface RefusesErasure
{
    public static function erasureRefusal(Model $subject): ?ErasureRefusal;
}
