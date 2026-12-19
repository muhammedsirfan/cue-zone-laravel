<?php

declare(strict_types=1);

use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

// Defence in depth behind the rich-text sanitiser: campaign and product bodies
// are stored HTML rendered with `dangerouslySetInnerHTML`, so a tag the
// allowlist ever lets through becomes script in every viewer's session.

beforeEach(function (): void {
    config(['security.csp.enabled' => true, 'security.csp.enforce' => true]);
    actingAsAdmin();
});

it('sends a nonce-based policy on an HTML response', function (): void {
    $policy = get('/settings/profile')->assertOk()->headers->get('Content-Security-Policy');

    expect($policy)
        ->toContain("script-src 'self' 'nonce-")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'none'")
        // 'unsafe-inline' in script-src would make the nonce decorative: a
        // browser that sees both ignores the nonce entirely.
        ->and($policy)->not->toContain("script-src 'self' 'unsafe-inline'");
});

it('stamps the same nonce onto the inline bootstrap script', function (): void {
    $response = get('/settings/profile')->assertOk();

    preg_match("/script-src [^;]*'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $matches);

    // The theme script runs before paint to avoid a flash of the wrong palette,
    // so it cannot be moved into the bundle. Without the nonce it is the first
    // thing an enforced policy blocks.
    expect($matches[1] ?? null)->not->toBeNull()
        ->and($response->getContent())->toContain('nonce="'.$matches[1].'"');
});

it('reaches the Reverb origin, which self never covers', function (): void {
    config([
        'broadcasting.connections.reverb.options.host' => 'realtime.example.com',
        'broadcasting.connections.reverb.options.port' => 8080,
        'broadcasting.connections.reverb.options.scheme' => 'https',
    ]);

    // Reverb runs on its own host and port, so the websocket is refused the
    // moment the policy is enforced unless connect-src names it.
    expect(get('/settings/profile')->headers->get('Content-Security-Policy'))
        ->toContain('wss://realtime.example.com:8080');
});

it('lets the Vite client start its blob SharedWorker while the dev server is hot', function (): void {
    $hot = public_path('hot');

    file_put_contents($hot, 'https://vite.example.test:5173');

    try {
        $policy = (string) get('/settings/profile')->assertOk()->headers->get('Content-Security-Policy');
    } finally {
        File::delete($hot);
    }

    expect($policy)
        ->toContain("worker-src 'self' blob:")
        ->and($policy)->toContain('https://vite.example.test:5173');
});

it('keeps the blob worker out of a built app', function (): void {
    expect(get('/settings/profile')->headers->get('Content-Security-Policy'))
        ->toContain("worker-src 'self';")
        ->not->toContain("worker-src 'self' blob:");
});

it('ships enforcing rather than merely reporting', function (): void {
    // Read from the file, because `beforeEach` above overrides the live config:
    // what a deployment actually gets is the shipped default, and a policy that
    // only reports protects nobody.
    $shipped = require config_path('security.php');

    expect($shipped['csp']['enforce'])->toBeTrue()
        ->and($shipped['csp']['enabled'])->toBeTrue();
})->skip(fn (): bool => env('CSP_ENFORCE') !== null, 'CSP_ENFORCE is pinned in this environment.');

it('downgrades to report-only when enforcement is switched off', function (): void {
    config(['security.csp.enforce' => false]);

    // The escape hatch for working out what a new dependency needs: report
    // everything, block nothing.
    $response = get('/settings/profile')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toBeNull()
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->not->toBeNull();
});

it('leaves non-HTML responses alone', function (): void {
    // A streamed download must not carry a policy computed over content this
    // middleware never sees.
    $response = getJson('/internal/notifications')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toBeNull()
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->toBeNull();
});

it('merges the project extension point into a directive', function (): void {
    config(['security.csp.extra' => ['img-src' => ['https://cdn.example.com']]]);

    expect(get('/settings/profile')->headers->get('Content-Security-Policy'))
        ->toContain('https://cdn.example.com');
});

it('allows the Turnstile script and frame only while the turnstile driver is active', function (): void {
    config(['captcha.driver' => 'turnstile']);
    $policy = get('/settings/profile')->assertOk()->headers->get('Content-Security-Policy');

    expect($policy)
        ->toMatch("#script-src [^;]*https://challenges\.cloudflare\.com#")
        ->toMatch("#frame-src 'self' https://challenges\.cloudflare\.com#")
        ->not->toMatch("#(default|style|connect|img)-src [^;]*challenges\.cloudflare#");

    foreach (['fake', 'none'] as $driver) {
        config(['captcha.driver' => $driver]);

        expect(get('/settings/profile')->headers->get('Content-Security-Policy'))
            ->not->toContain('challenges.cloudflare.com')
            ->not->toContain('frame-src');
    }
});

it('keeps the fallback sources of frame-src when Turnstile adds its origin', function (): void {
    config(['captcha.driver' => 'turnstile', 'security.csp.directives.child-src' => ['https://child.example.com']]);

    expect(get('/settings/profile')->headers->get('Content-Security-Policy'))
        ->toContain('frame-src https://child.example.com https://challenges.cloudflare.com');

    config(['security.csp.directives.frame-src' => ['https://frames.example.com']]);

    expect(get('/settings/profile')->headers->get('Content-Security-Policy'))
        ->toContain('frame-src https://frames.example.com https://challenges.cloudflare.com');
});

it('falls back to default-src, then to self, for frame-src when Turnstile adds its origin', function (): void {
    config(['captcha.driver' => 'turnstile', 'security.csp.directives.default-src' => ["'self'", 'https://default.example.com']]);

    expect(get('/settings/profile')->headers->get('Content-Security-Policy'))
        ->toContain("frame-src 'self' https://default.example.com https://challenges.cloudflare.com");

    config(['security.csp.directives' => Illuminate\Support\Arr::except(config('security.csp.directives'), 'default-src')]);

    expect(get('/settings/profile')->headers->get('Content-Security-Policy'))
        ->toContain("frame-src 'self' https://challenges.cloudflare.com");
});

it('sets the transport security headers on a page response', function (): void {
    $response = get('/settings/profile')->assertOk();

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin');
});

it('sends HSTS only over https', function (): void {
    expect(get('/settings/profile')->assertOk()->headers->get('Strict-Transport-Security'))->toBeNull();

    $secure = $this->get('https://localhost/settings/profile')->assertOk();

    expect($secure->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000; includeSubDomains');
});

it('leaves a header the response already set alone', function (): void {
    // A download route that sets `nosniff` deliberately must not be overruled.
    Route::middleware('web')->get('/test/explicit-header', fn (): Response => response('body')->withHeaders([
        'X-Content-Type-Options' => 'nosniff; version=1',
    ]));

    expect($this->get('/test/explicit-header')->assertOk()->headers->get('X-Content-Type-Options'))
        ->toBe('nosniff; version=1');
});

it('can be turned off entirely', function (): void {
    config(['security.csp.enabled' => false]);

    $response = get('/settings/profile')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toBeNull()
        // The nonce goes with it, rather than being left stamped on tags no
        // policy governs.
        ->and(Vite::cspNonce())->toBeNull();
});

it('carries the policy and a matching nonce on an unmatched URL', function (): void {
    // Production renders the Inertia error page, and an unmatched route 404s in
    // the router before any route middleware runs, so the policy has to be global.
    app()->detectEnvironment(fn (): string => 'production');

    $response = get('/no-such-page')->assertNotFound();

    preg_match("/script-src [^;]*'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $matches);

    expect($matches[1] ?? null)->not->toBeNull()
        ->and($response->getContent())->toContain('nonce="'.$matches[1].'"');
});

it('carries the policy on the maintenance page', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $mode = Mockery::mock(MaintenanceMode::class);
    $mode->shouldReceive('active')->andReturnTrue();
    $mode->shouldReceive('data')->andReturn(['status' => 503]);
    app()->instance(MaintenanceMode::class, $mode);

    $response = get('/settings/profile')->assertStatus(503);

    preg_match("/script-src [^;]*'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $matches);

    expect($matches[1] ?? null)->not->toBeNull()
        ->and($response->getContent())->toContain('nonce="'.$matches[1].'"');
});

it('keeps the policy off an unknown api path', function (): void {
    $response = getJson('/api/no-such-endpoint')->assertNotFound();

    expect($response->headers->get('Content-Security-Policy'))->toBeNull()
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('keeps the policy off a streamed CSV export', function (): void {
    $response = get(route('admin.audits.export', ['format' => 'csv']))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->headers->get('Content-Security-Policy'))->toBeNull()
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->toBeNull()
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('keeps the policy off a streamed file download', function (): void {
    Storage::fake('local');
    $path = config('backup.backup.name').'/2026-01-02-03-04-05.zip';
    Storage::disk('local')->put($path, 'archive');

    $response = get(route('backups.download', ['path' => $path]))->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toBeNull();
});

it('sends one policy header with one nonce on a normal page', function (): void {
    $response = get('/settings/profile')->assertOk();

    preg_match_all("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $matches);
    preg_match_all('/nonce="([^"]+)"/', (string) $response->getContent(), $tags);

    expect($matches[1])->toHaveCount(1)
        ->and($response->headers->all('Content-Security-Policy'))->toHaveCount(1)
        ->and(array_unique($tags[1]))->toBe([$matches[1][0]]);
});

it('keeps the policy off an empty 204 response', function (): void {
    // Symfony strips Content-Type from a 204, so "no Content-Type" alone cannot
    // mean HTML.
    Route::middleware('api')->get('/api/test/no-content', fn (): Response => response()->noContent());

    $response = getJson('/api/test/no-content')->assertNoContent();

    expect($response->headers->get('Content-Security-Policy'))->toBeNull();
});

it('keeps the policy off a CORS preflight', function (): void {
    // HandleCors answers the preflight with a bodiless 204 and no Content-Type.
    // Pinned, so a project's own CORS config cannot turn this into a router 404.
    config(['cors.paths' => ['api/*'], 'cors.allowed_origins' => ['*'], 'cors.allowed_methods' => ['*']]);

    $response = $this->call('OPTIONS', '/api/no-such-endpoint', server: [
        'HTTP_ORIGIN' => 'https://app.example.com',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ]);

    expect($response->getStatusCode())->toBe(204)
        ->and($response->headers->get('Content-Security-Policy'))->toBeNull();
});

it('declares an exception-rendered page as HTML, with or without the policy', function (bool $enabled): void {
    // The page has no Content-Type of its own, and nosniff stops a browser
    // guessing one when the server does not add a default at send time.
    config(['security.csp.enabled' => $enabled]);
    app()->detectEnvironment(fn (): string => 'production');

    $response = get('/no-such-page')->assertNotFound();

    expect($response->headers->get('Content-Type'))->toBe('text/html; charset=UTF-8')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
})->with(['policy on' => true, 'policy off' => false]);
