<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Support\Http\UserAgent;
use Illuminate\Support\Facades\Request;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Contracts\Resolver;

/**
 * The package default copies the raw header into a varchar(1023) utf8 column.
 * A header the client controls can be longer than that or not be UTF-8 at all,
 * and either fails the insert — 500ing the request the audit was meant to record.
 */
final class UserAgentResolver implements Resolver
{
    public static function resolve(Auditable $auditable): ?string
    {
        $agent = $auditable->preloadedResolverData['user_agent'] ?? Request::header('User-Agent');

        return UserAgent::normalise(is_string($agent) ? $agent : null, UserAgent::AUDIT_MAX);
    }
}
