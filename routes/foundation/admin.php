<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\NotificationCampaignController;
use App\Http\Controllers\Admin\UserDeviceController;
use App\Http\Controllers\Dev\MailPreviewController;
use App\Http\Controllers\Shared\RoleController;
use App\Http\Controllers\Shared\UserController;
use Illuminate\Support\Facades\Route;

/*
 * The admin surface the foundation ships. The project declares its own group
 * with the same prefix in routes/panels/admin.php — including `admin.dashboard`,
 * which FoundationPanel::Admin->home() names.
 */
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'panel:admin'])
    ->group(function (): void {
        // Push notification campaigns
        Route::post('notifications/preview', [NotificationCampaignController::class, 'preview'])->middleware('throttle:campaign-preview')->name('notifications.preview');
        Route::get('notifications/export', [NotificationCampaignController::class, 'export'])->middleware('throttle:exports')->name('notifications.export');
        Route::get('notifications/users', [NotificationCampaignController::class, 'users'])->middleware('throttle:admin-lookups')->name('notifications.users');
        Route::get('notifications/customers', [NotificationCampaignController::class, 'customers'])->middleware('throttle:admin-lookups')->name('notifications.customers');
        Route::delete('notifications/bulk', [NotificationCampaignController::class, 'bulkDestroy'])->name('notifications.bulk-destroy');
        Route::post('notifications/{notification}/cancel', [NotificationCampaignController::class, 'cancel'])->name('notifications.cancel');
        Route::resource('notifications', NotificationCampaignController::class)
            ->only(['index', 'create', 'store', 'show', 'destroy'])
            ->middleware('precognitive');

        // Registered push devices — an inventory, not a CRUD resource.
        Route::get('devices/export', [UserDeviceController::class, 'export'])->middleware('throttle:exports')->name('devices.export');
        Route::delete('devices/bulk', [UserDeviceController::class, 'bulkDestroy'])->name('devices.bulk-destroy');
        Route::patch('devices/{device}/cell', [UserDeviceController::class, 'updateCell'])->name('devices.cell');
        Route::resource('devices', UserDeviceController::class)->only(['index', 'destroy']);

        // Audit log — read-only review surface, admin panel only.
        Route::get('audits/export', [AuditController::class, 'export'])->middleware('throttle:exports')->name('audits.export');
        Route::get('audits', [AuditController::class, 'index'])->name('audits.index');

        // Management surface — main users (built-in role holders) only.
        //
        // Every write here changes who can do what, so the mutating verbs also
        // require a recent password confirmation. Reads stay unguarded so the
        // step-up only fires when something is actually about to change; the
        // JSON `cell` endpoints are excluded because `RequirePassword` answers
        // XHR with a 423 the table has no handling for.
        Route::middleware('main')->group(function (): void {
            // Roles
            Route::get('roles/search', [RoleController::class, 'search'])->middleware('throttle:admin-lookups')->name('roles.search');
            // No `show`: roles have no detail page — the index dialog and the edit
            // screen are the whole surface — and a registered route with no
            // component 500s in the browser.
            Route::resource('roles', RoleController::class)
                ->except(['show'])
                ->middleware('precognitive')
                ->middlewareFor(['store', 'update', 'destroy'], 'password.confirm');

            // Users are created/edited via a dialog on the index page.
            Route::get('users/export', [UserController::class, 'export'])->middleware('throttle:exports')->name('users.export');
            Route::patch('users/{user}/cell', [UserController::class, 'updateCell'])->name('users.cell');
            Route::resource('users', UserController::class)
                ->only(['index', 'store', 'update', 'destroy'])
                ->middleware('precognitive')
                ->middlewareFor(['store', 'update', 'destroy'], 'password.confirm');
        });
    });

// Every foundation mail with sample data, for staff while designing the brand.
// Registered only in local, staging and testing, so anywhere else even a guest
// gets a 404 rather than a redirect to the login page.
if (app()->environment(['local', 'staging', 'testing'])) {
    Route::get('dev/mail-previews', MailPreviewController::class)
        ->middleware('auth')
        ->name('dev.mail-previews');
}
