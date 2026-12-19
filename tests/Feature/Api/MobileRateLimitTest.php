<?php

declare(strict_types=1);

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\getJson;

// The limiter closure reads config per request, so a project changes the volume
// from config/project/mobile.php or MOBILE_PUBLIC_RATE_LIMIT without touching
// the provider.
function mobilePublicLimit(): Limit
{
    $limit = RateLimiter::limiter('mobile-public')(Request::create('/api/v1/app/status', 'GET'));

    return $limit instanceof Limit ? $limit : throw new RuntimeException('Expected a single limit.');
}

it('allows sixty public requests a minute by default', function (): void {
    expect(mobilePublicLimit()->maxAttempts)->toBe(60)
        ->and(mobilePublicLimit()->decaySeconds)->toBe(60);
});

it('takes the public limit from config', function (): void {
    config(['mobile.rate_limits.public' => 120]);

    expect(mobilePublicLimit()->maxAttempts)->toBe(120);
});

it('lets a project override the public limit', function (): void {
    config(['project.mobile.rate_limits' => ['public' => 15]]);

    App\Support\ProjectConfig::merge(app('config'));

    expect(mobilePublicLimit()->maxAttempts)->toBe(15);
});

it('answers 429 on the request after the configured public limit', function (): void {
    config(['mobile.rate_limits.public' => 2]);
    RateLimiter::clear('public|127.0.0.1');

    getJson('/api/v1/app/status')->assertOk();
    getJson('/api/v1/app/status')->assertOk();
    getJson('/api/v1/app/status')->assertTooManyRequests();
});
