<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\RateLimiter;

// api.md: every api route is throttled by a named limiter, never by `throttle:N,1`.
it('throttles every api route through a registered named limiter', function (): void {
    $offenders = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/'))
        ->reject(function (Route $route): bool {
            $limiters = collect($route->gatherMiddleware())
                ->filter(fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'throttle:'))
                ->map(fn (string $middleware): string => explode(',', mb_substr($middleware, 9))[0]);

            return $limiters->isNotEmpty()
                && $limiters->every(fn (string $name): bool => RateLimiter::limiter($name) !== null);
        })
        ->map(fn (Route $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});
