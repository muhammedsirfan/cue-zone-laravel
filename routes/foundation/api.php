<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\DeviceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * The public, token-authenticated API for clients that are not this app's own
 * browser session — mobile apps and third parties.
 *
 * Registered via `withRouting(api: ...)` in bootstrap/app.php, so every route
 * here is stateless (no session, no CSRF) and already prefixed `api/`.
 *
 * The browser's own XHR endpoints are NOT here: they are session-authenticated
 * and live under `internal/` in routes/foundation/shared.php. Keep that split — mixing the
 * two is what made `api/` unusable for real clients before.
 *
 * Versioned from the start: breaking a payload shape means adding `v2`, never
 * editing `v1` in place, because a shipped mobile client cannot be redeployed.
 */
Route::prefix('v1')
    ->name('api.v1.')
    // `customer.not`: a customer token authenticates through `auth:sanctum` too,
    // and must not reach a route written for dashboard users.
    // staff.active: a disabled or erased staff user's token is refused and deleted.
    ->middleware(['auth:sanctum', 'customer.not', 'staff.active', 'throttle:staff-api'])
    ->group(function (): void {
        Route::get('user', fn (Request $request) => $request->user()->only(['uuid', 'name', 'email']))
            ->name('user');

        Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
        Route::post('devices', [DeviceController::class, 'store'])
            ->middleware('throttle:staff-devices')
            ->name('devices.store');
    });

// The customer (mobile app) API is a separate identity with its own file.
require __DIR__.'/mobile.php';
