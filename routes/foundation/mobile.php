<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AppStatusController;
use App\Http\Controllers\Api\V1\Customer\AuthController;
use App\Http\Controllers\Api\V1\Customer\BroadcastingController;
use App\Http\Controllers\Api\V1\Customer\DeviceController;
use App\Http\Controllers\Api\V1\Customer\MeController;
use App\Http\Controllers\Api\V1\Customer\NotificationController;
use App\Http\Controllers\Api\V1\Customer\NotificationPreferenceController;
use App\Http\Controllers\Api\V1\Customer\PasswordController;
use App\Http\Controllers\Api\V1\Customer\UploadController;
use Illuminate\Support\Facades\Route;

/*
 * The customer (mobile app) API, mounted under `api/v1/customer`.
 *
 * Required from routes/foundation/api.php, so it is stateless (no session, no
 * CSRF) and already prefixed `api/`. Customers are a different identity from the
 * staff users behind the rest of `api/v1`: every authenticated route here passes
 * through `customer`, which refuses staff tokens, and the staff routes refuse
 * customer tokens in return.
 *
 * Later additions go above the two marker comments so the file keeps its shape.
 */
Route::prefix('v1/customer')
    ->name('api.v1.customer.')
    ->middleware('mobile.maintenance')
    ->group(function (): void {
        Route::prefix('auth')
            ->name('auth.')
            ->middleware('throttle:mobile-auth')
            ->group(function (): void {
                Route::post('login', [AuthController::class, 'login'])->name('login');

                Route::post('forgot-password', [PasswordController::class, 'forgot'])->name('forgot-password');
                Route::post('reset-password', [PasswordController::class, 'reset'])->name('reset-password');

                // Public customer routes above this line.
            });

        Route::middleware(['auth:sanctum', 'customer', 'throttle:mobile-api'])
            ->group(function (): void {
                Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

                Route::post('auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');
                Route::get('auth/tokens', [AuthController::class, 'tokens'])->name('auth.tokens.index');
                Route::delete('auth/tokens/{tokenId}', [AuthController::class, 'revokeToken'])->name('auth.tokens.destroy');

                Route::get('me', [MeController::class, 'show'])->name('me.show');
                Route::patch('me', [MeController::class, 'update'])->name('me.update');
                Route::put('me/password', [MeController::class, 'updatePassword'])->name('me.password');
                Route::delete('me', [MeController::class, 'destroy'])->name('me.destroy');

                Route::get('me/notification-preferences', [NotificationPreferenceController::class, 'show'])->name('me.notification-preferences.show');
                Route::put('me/notification-preferences', [NotificationPreferenceController::class, 'update'])->name('me.notification-preferences.update');

                Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
                Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
                Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
                Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');

                Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
                Route::post('devices', [DeviceController::class, 'store'])
                    ->middleware(['throttle:mobile-devices', 'idempotent'])
                    ->name('devices.store');
                Route::delete('devices/{deviceId}', [DeviceController::class, 'destroy'])->name('devices.destroy');

                Route::post('broadcasting/auth', [BroadcastingController::class, 'auth'])->name('broadcasting.auth');

                Route::post('uploads', [UploadController::class, 'store'])
                    ->middleware('idempotent')
                    ->name('uploads.store');

                // Authenticated customer routes above this line.
            });
    });

// Public and unauthenticated: the app asks it before it has, or needs, a token.
Route::get('v1/app/status', AppStatusController::class)
    ->middleware('throttle:mobile-public')
    ->name('api.v1.app.status');
