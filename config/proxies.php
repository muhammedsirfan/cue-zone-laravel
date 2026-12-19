<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Addresses or CIDR ranges of the load balancers whose X-Forwarded-For,
    | -Port and -Proto headers are believed, so `request()->ip()` is the real
    | client rather than the balancer. `TRUSTED_PROXIES` is a comma separated
    | list. Empty, the default, trusts no proxy: `ip()` is `REMOTE_ADDR`, so a
    | spoofed X-Forwarded-For can never pick its own rate-limit bucket.
    |
    | Never use `*`, `**` or a `/0` range. They trust every hop, so `ip()`
    | becomes the leftmost X-Forwarded-For entry, which the caller writes, and
    | per-IP lockouts and throttles hand out a fresh bucket per request.
    | Production refuses to serve with one (App\Support\ProductionConfigCheck);
    | list the proxy's own address or CIDR.
    | X-Forwarded-Host is never trusted, so a forwarded host cannot poison
    | generated URLs such as password reset links.
    |
    */

    'trusted' => array_values(array_filter(array_map(
        mb_trim(...),
        explode(',', (string) env('TRUSTED_PROXIES', '')),
    ), fn (string $entry): bool => $entry !== '')),

];
