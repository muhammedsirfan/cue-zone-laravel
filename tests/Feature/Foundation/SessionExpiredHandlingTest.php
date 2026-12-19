<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Support\SessionKey;

it('redirects an expired Inertia session back with a warning toast', function (): void {
    Route::post('/_test/token-mismatch', function (): void {
        throw new Illuminate\Session\TokenMismatchException;
    });

    $response = $this->from('/login')->post('/_test/token-mismatch', [], ['X-Inertia' => 'true']);

    $response->assertRedirect('/login');

    expect(session()->get(SessionKey::FLASH_DATA)['toast'] ?? null)->toBe([
        'type' => 'warning',
        'message' => 'Your session expired. Please try again.',
    ]);
});
