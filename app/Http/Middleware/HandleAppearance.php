<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

final class HandleAppearance
{
    private const array APPEARANCES = ['light', 'dark', 'system'];

    /** @param  Closure(Request): (Response)  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $default = $this->valid(config('appearance.default')) ?? 'system';

        View::share('defaultAppearance', $default);
        View::share('appearance', $this->valid($request->cookie('appearance')) ?? $default);

        return $next($request);
    }

    /** The cookie is client-written and the config is hand-edited, so neither is trusted. */
    private function valid(mixed $value): ?string
    {
        return is_string($value) && in_array($value, self::APPEARANCES, true) ? $value : null;
    }
}
