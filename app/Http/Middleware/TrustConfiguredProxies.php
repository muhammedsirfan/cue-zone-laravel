<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

/**
 * Laravel's TrustProxies, fed from `proxies.trusted` on every request.
 *
 * `trustProxies(at:)` in bootstrap/app.php runs when the HTTP kernel is
 * resolved, before configuration loads, so it cannot read config. The stock
 * middleware also treats an empty list as "unset", which on a Forge, Vapor or
 * Laravel Cloud host trusts every peer; here an empty list trusts nobody.
 * X-Forwarded-Host is left out of the trusted headers so a client-supplied
 * host cannot reach URL generation.
 */
final class TrustConfiguredProxies extends TrustProxies
{
    protected function headers(): int
    {
        return Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO;
    }

    protected function setTrustedProxyIpAddresses(Request $request): void
    {
        /** @var list<string> $trusted */
        $trusted = config('proxies.trusted', []);

        if (in_array('*', $trusted, true)) {
            $this->setTrustedProxyIpAddressesToTheCallingIp($request);

            return;
        }

        $this->setTrustedProxyIpAddressesToSpecificIps($request, $trusted);
    }
}
