<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * Export the OpenAPI document as the routes describe it right now.
 *
 * @return array<string, mixed>
 */
function freshOpenApiDocument(): array
{
    $path = sys_get_temp_dir().'/openapi-'.bin2hex(random_bytes(6)).'.json';

    Artisan::call('scramble:export', ['--path' => $path]);

    $document = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

    File::delete($path);

    return $document;
}

/** @param  array<string, mixed>  $document */
function documentsOperation(array $document, string $method, string $pathSuffix): bool
{
    foreach ($document['paths'] as $path => $operations) {
        if (str_ends_with((string) $path, $pathSuffix) && array_key_exists($method, $operations)) {
            return true;
        }
    }

    return false;
}

it('keeps the committed OpenAPI file in step with the routes', function (): void {
    onlyInTemplate();

    $committed = json_decode((string) file_get_contents(base_path('docs/foundation/api/openapi.json')), true, 512, JSON_THROW_ON_ERROR);

    $this->assertEquals(
        $committed,
        freshOpenApiDocument(),
        'docs/foundation/api/openapi.json is stale. Regenerate it with: APP_ENV=testing php artisan scramble:export --path=docs/foundation/api/openapi.json',
    );
});

it('documents the customer and app-status surface and nothing else', function (): void {
    $paths = array_keys(freshOpenApiDocument()['paths']);

    expect($paths)->not->toBeEmpty();

    foreach ($paths as $path) {
        $this->assertTrue(
            str_contains((string) $path, '/customer/') || str_ends_with((string) $path, '/app/status'),
            "Unexpected documented path [{$path}]",
        );
    }
});

it('documents every operation the mobile app consumes', function (): void {
    $document = freshOpenApiDocument();

    foreach ([
        ['post', '/customer/auth/login'],
        ['post', '/customer/auth/logout'],
        ['post', '/customer/auth/logout-all'],
        ['get', '/customer/auth/tokens'],
        ['delete', '/customer/auth/tokens/{tokenId}'],
        ['post', '/customer/auth/forgot-password'],
        ['post', '/customer/auth/reset-password'],
        ['get', '/customer/me'],
        ['patch', '/customer/me'],
        ['put', '/customer/me/password'],
        ['delete', '/customer/me'],
        ['get', '/customer/notifications'],
        ['post', '/customer/notifications/read-all'],
        ['patch', '/customer/notifications/{notification}/read'],
        ['delete', '/customer/notifications/{notification}'],
        ['get', '/customer/devices'],
        ['post', '/customer/devices'],
        ['delete', '/customer/devices/{deviceId}'],
        ['get', '/app/status'],
    ] as [$method, $suffix]) {
        $this->assertTrue(documentsOperation($document, $method, $suffix), "Not documented: {$method} {$suffix}");
    }
});

it('never documents the staff API or the browser endpoints', function (): void {
    $paths = array_keys(freshOpenApiDocument()['paths']);

    foreach ($paths as $path) {
        expect((string) $path)->not->toContain('/internal/')
            ->and((string) $path)->not->toEndWith('/v1/user')
            ->and((string) $path)->not->toEndWith('/v1/devices');
    }
});
