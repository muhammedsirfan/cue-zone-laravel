<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use OwenIt\Auditing\Contracts\UserResolver as UserResolverContract;

/**
 * Names the real actor behind an audited change, including API token holders.
 *
 * Dashboard sessions and impersonation resolve exactly as
 * {@see ImpersonationAwareUserResolver} does. With no session actor, a Sanctum
 * token holder is the actor, but only a staff user or a customer: any other
 * token model stays unnamed so an audit never points at an identity this
 * resolver does not vouch for.
 */
final class ApiAwareUserResolver implements UserResolverContract
{
    /**
     * @return Authenticatable|null
     */
    public static function resolve()
    {
        $sessionActor = ImpersonationAwareUserResolver::resolve();

        if ($sessionActor !== null) {
            return $sessionActor;
        }

        $holder = Auth::guard('sanctum')->user();

        return $holder instanceof User || $holder instanceof Customer ? $holder : null;
    }
}
