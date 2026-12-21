<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Emit a nonce-based Content-Security-Policy, plus the transport-level headers.
 *
 * The nonce is generated BEFORE the response is built, because `Vite::useCspNonce()`
 * is what makes `@vite` and `@fonts` stamp their tags with it — after the view
 * has rendered is too late, and the app's own bundle would be the first thing
 * the policy blocked.
 *
 * Only HTML responses carry the policy. A JSON response has no scripts to
 * govern, and a streamed download (backups, the access-request export) must not
 * have a header computed over content this never sees.
 */
final class AddContentSecurityPolicy
{
    /** The widget script and its iframe; allowed only while the Turnstile driver is active. */
    private const string TURNSTILE_ORIGIN = 'https://challenges.cloudflare.com';

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = config('security.csp.enabled', true)
            ? Vite::useCspNonce(Str::random(32))
            : null;

        $response = $next($request);

        $this->declareHtml($response);
        $this->addSecurityHeaders($request, $response);

        if ($nonce === null || ! $this->isHtml($response)) {
            return $response;
        }

        $header = config('security.csp.enforce', false)
            ? 'Content-Security-Policy'
            : 'Content-Security-Policy-Report-Only';

        $response->headers->set($header, $this->policy($nonce));

        return $response;
    }

    /**
     * Headers that hold for any response, not just a rendered page. A response
     * that already set one keeps its own value: a download route that sets
     * `nosniff` deliberately knows better than this middleware does.
     */
    private function addSecurityHeaders(Request $request, Response $response): void
    {
        $this->setDefault($response, 'X-Content-Type-Options', 'nosniff');
        $this->setDefault($response, 'Referrer-Policy', 'strict-origin-when-cross-origin');

        if ($request->isSecure()) {
            // `includeSubDomains` only over https: announcing it on a plain-http
            // response pins subdomains to https with nothing serving it.
            $this->setDefault($response, 'Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
    }

    private function setDefault(Response $response, string $name, string $value): void
    {
        if (! $response->headers->has($name)) {
            $response->headers->set($name, $value);
        }
    }

    /**
     * PHP-FPM adds text/html at send time, other servers do not, and `nosniff`
     * then shows the page as source. Runs with the policy off too.
     */
    private function declareHtml(Response $response): void
    {
        if (! $response->headers->has('Content-Type') && $this->isHtml($response)) {
            $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        }
    }

    private function isHtml(Response $response): bool
    {
        // An exception-rendered page (404, maintenance) is never prepared, so it has
        // no Content-Type until declareHtml() sets one. A bodiless 204 or CORS
        // preflight lacks one too, but has no page to govern.
        if (! $response->headers->has('Content-Type')) {
            return ! $response->isEmpty()
                && ! $response instanceof StreamedResponse
                && ! $response instanceof BinaryFileResponse;
        }

        return str_contains((string) $response->headers->get('Content-Type'), 'text/html');
    }

    private function policy(string $nonce): string
    {
        $directives = $this->directives($nonce);

        $parts = [];

        foreach ($directives as $name => $sources) {
            $parts[] = $sources === []
                ? $name
                : $name.' '.implode(' ', array_values(array_unique($sources)));
        }

        $reportUri = config('security.csp.report_uri');

        if (is_string($reportUri) && $reportUri !== '') {
            $parts[] = "report-uri {$reportUri}";
        }

        return implode('; ', $parts);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function directives(string $nonce): array
    {
        /** @var array<string, array<int, string>> $directives */
        $directives = config('security.csp.directives', []);

        if (request()->routeIs('assistant.open', 'booking.create')) {
            $directives['connect-src'][] = 'wss://generativelanguage.googleapis.com';
        }

        $directives['script-src'][] = "'nonce-{$nonce}'";

        foreach ((array) config('security.csp.extra', []) as $name => $sources) {
            $directives[$name] = [...($directives[$name] ?? []), ...(array) $sources];
        }

        if (config('captcha.driver') === 'turnstile') {
            $directives['script-src'][] = self::TURNSTILE_ORIGIN;
            $directives['frame-src'] = [...($directives['frame-src'] ?? $directives['child-src'] ?? $directives['default-src'] ?? ["'self'"]), self::TURNSTILE_ORIGIN];
        }

        foreach ($this->realtimeOrigins() as $origin) {
            $directives['connect-src'][] = $origin;
        }

        if (Vite::isRunningHot()) {
            return $this->allowViteDevServer($directives);
        }

        return $directives;
    }

    /**
     * Reverb runs on its own host and port, so `'self'` never covers it and the
     * websocket is refused the moment the policy is enforced.
     *
     * @return array<int, string>
     */
    private function realtimeOrigins(): array
    {
        $host = config('broadcasting.connections.reverb.options.host');

        if (! is_string($host) || $host === '') {
            return [];
        }

        $scheme = config('broadcasting.connections.reverb.options.scheme') === 'https' ? 'wss' : 'ws';
        $port = config('broadcasting.connections.reverb.options.port');

        $origin = "{$scheme}://{$host}";

        return [is_numeric($port) ? "{$origin}:{$port}" : $origin];
    }

    /**
     * Vite's dev server serves the modules from its own origin over HTTP and
     * pushes HMR over a websocket, and React Fast Refresh compiles with `eval`.
     * None of that exists in a built app, so the relaxation is scoped to the
     * hot-file check rather than to `app()->isLocal()` — a local machine running
     * against a real build gets the production policy.
     *
     * @param  array<string, array<int, string>>  $directives
     * @return array<string, array<int, string>>
     */
    private function allowViteDevServer(array $directives): array
    {
        $origin = $this->viteDevOrigin();

        $directives['script-src'][] = "'unsafe-eval'";
        $directives['script-src'][] = $origin;
        $directives['style-src'][] = $origin;
        $directives['connect-src'][] = $origin;
        $directives['connect-src'][] = Str::replaceStart('http', 'ws', $origin);

        $directives['worker-src'][] = 'blob:';

        return $directives;
    }

    private function viteDevOrigin(): string
    {
        $hot = (string) file_get_contents(public_path('hot'));

        // The hot file holds the dev server URL; keep only its origin, since a
        // CSP source with a path would only match assets below that path.
        $parts = parse_url(mb_trim($hot));

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return 'http://localhost:5173';
        }

        $port = isset($parts['port']) ? ":{$parts['port']}" : '';

        return "{$parts['scheme']}://{$parts['host']}{$port}";
    }
}
