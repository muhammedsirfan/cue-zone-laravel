<?php

declare(strict_types=1);

/**
 * config/reverb.php evaluated again under a controlled environment, because the
 * application's own copy was resolved at boot.
 *
 * @return list<string>
 */
function reverbAllowedOrigins(?string $origins): array
{
    $previous = $_ENV['REVERB_ALLOWED_ORIGINS'] ?? null;
    $_ENV['REVERB_ALLOWED_ORIGINS'] = $origins;

    try {
        $config = require config_path('reverb.php');
    } finally {
        $_ENV['REVERB_ALLOWED_ORIGINS'] = $previous;
    }

    return $config['apps']['apps'][0]['allowed_origins'];
}

it('falls back to the host of APP_URL, never to a wildcard', function (): void {
    $appHost = parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost';

    expect(reverbAllowedOrigins(null))->toBe([$appHost])
        ->and(reverbAllowedOrigins(''))->toBe([$appHost]);
});

it('reads a comma separated list from REVERB_ALLOWED_ORIGINS', function (): void {
    expect(reverbAllowedOrigins('app.example.test, admin.example.test'))
        ->toBe(['app.example.test', 'admin.example.test']);
});

it('drops blank entries, which would otherwise match a client that sends no Origin', function (): void {
    expect(reverbAllowedOrigins('app.example.test,, ,'))->toBe(['app.example.test']);
});
