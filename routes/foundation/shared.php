<?php

declare(strict_types=1);

use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\ImpersonateController;
use App\Http\Controllers\Settings\BackupController;
use App\Http\Controllers\Settings\ExportController;
use App\Http\Controllers\Settings\NotificationInboxController;
use App\Http\Controllers\Settings\NotificationPreferenceController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Shared\DraftController;
use App\Http\Controllers\Shared\RecordSearchController;
use App\Http\Controllers\Shared\SavedTableViewController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 * Cross-panel surface: routes every signed-in user reaches regardless of which
 * panel they belong to — session, impersonation, uploads, file serving, device
 * registration, personal settings, and the admin-gated backups screen.
 * Deliberately unprefixed; panel-scoped routes live in routes/panels/.
 */
Route::middleware('auth')->group(function (): void {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');

    // Impersonation ("login as") — unprefixed and shared across panels, since
    // starting/leaving crosses panel boundaries. Who may impersonate whom is
    // enforced in ImpersonateController via User::canImpersonateUser(). The
    // leave route stays open to every authenticated user so an impersonated
    // (possibly low-privilege) session can always exit.
    // Assuming another identity is the most sensitive action in the app, so it
    // is throttled and requires a recent password confirmation.
    Route::post('impersonate/{user}', [ImpersonateController::class, 'start'])
        ->middleware(['throttle:impersonate', 'password.confirm'])
        ->name('impersonate.start');
    Route::post('impersonate-leave', [ImpersonateController::class, 'leave'])->name('impersonate.leave');

    // Step-up screen the `password.confirm` middleware redirects to.
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');
    Route::post('confirm-password/code', [ConfirmablePasswordController::class, 'sendCode'])
        ->middleware('throttle:password-check')
        ->name('password.confirm.code');
    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:password-check')
        ->name('password.confirm.store');

    // Generic direct/temporary file upload (async "upload before submit").
    // Session-authenticated + CSRF-protected via the `web` group. These are the
    // browser's own XHR endpoints, NOT a public API — they live under `internal/`
    // so the `api/` prefix belongs solely to the token-authenticated
    // routes/api.php. `internal/*` paths
    // render JSON errors (see bootstrap/app.php) so 422s reach the frontend.
    // Throttled because it accepts large files and post-processes images: this
    // is the one authenticated endpoint that can burn disk and CPU in a loop.
    Route::post('internal/upload', [UploadController::class, 'store'])
        ->middleware('throttle:uploads')
        ->name('upload');

    Route::post('internal/drafts', [DraftController::class, 'store'])
        ->middleware('throttle:drafts')
        ->name('drafts.store');
    Route::delete('internal/drafts/{formKey}', [DraftController::class, 'destroy'])
        ->where('formKey', '[a-z0-9_.-]+')
        ->middleware('throttle:drafts')
        ->name('drafts.destroy');

    // Saved table views. The owner alone may change or delete one; a shared view
    // is only ever read, through the table payload, inside its owner's panel.
    Route::post('internal/table-views', [SavedTableViewController::class, 'store'])
        ->middleware(['throttle:table-views', 'precognitive'])
        ->name('table-views.store');
    Route::patch('internal/table-views/{savedTableView:uuid}', [SavedTableViewController::class, 'update'])
        ->middleware(['throttle:table-views', 'precognitive'])
        ->name('table-views.update');
    Route::delete('internal/table-views/{savedTableView:uuid}', [SavedTableViewController::class, 'destroy'])
        ->middleware('throttle:table-views')
        ->name('table-views.destroy');

    Route::post('internal/search/records', RecordSearchController::class)
        ->middleware('throttle:search')->name('search.submit');

    Route::get('internal/search/records', RecordSearchController::class)
        ->middleware('throttle:search')
        ->name('search.records');

    // Files the web server cannot serve: staged uploads (always on a private
    // disk) and permanent files on a private disk. Both signed and expiring;
    // `staged` additionally re-checks ownership, because a signature proves
    // where a URL came from, not who is holding it. The staged route is
    // declared first so it wins over the `{disk}` wildcard below.
    Route::get('files/staged/{token}', [FileController::class, 'staged'])
        ->middleware('signed')
        ->name('files.staged');

    Route::get('files/{disk}/{path}', [FileController::class, 'show'])
        ->where('path', '.*')
        ->middleware('signed')
        ->name('files.show');

    // Push device registry — session-authenticated for the browser client.
    Route::post('internal/devices', [DeviceController::class, 'store'])
        ->middleware('throttle:devices')
        ->name('devices.register');
    Route::patch('internal/devices/heartbeat', [DeviceController::class, 'heartbeat'])
        ->middleware('throttle:device-heartbeat')
        ->name('devices.heartbeat');
    Route::delete('internal/devices', [DeviceController::class, 'destroy'])->name('devices.unregister');

    // Settings — shared by every authenticated user in any panel (unprefixed).
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');

    // Credential changes are blocked while impersonating — otherwise an
    // impersonator could take over the account they are standing in for.
    Route::patch('settings/profile', [ProfileController::class, 'update'])
        ->middleware(['throttle:password-check', 'impersonate.protect'])
        ->name('profile.update');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');

    // No `password.confirm` here: PasswordUpdateRequest already requires the
    // current password, so the step-up would be a second prompt for the same
    // secret.
    Route::put('settings/password', [PasswordController::class, 'update'])
        ->middleware(['throttle:password-check', 'impersonate.protect'])
        ->name('password.update');

    Route::get('settings/appearance', fn () => Inertia::render('settings/appearance'))->name('appearance.edit');

    Route::get('settings/privacy', function () {
        abort_unless(filled(config('privacy.notice.contact.email')), 404);

        return Inertia::render('settings/privacy', ['notice' => config('privacy.notice')]);
    })->name('privacy.show');

    // Background table exports: the caller's own, and only while ready and unexpired.
    Route::get('settings/exports', [ExportController::class, 'index'])->name('exports.index');
    Route::post('settings/exports', [ExportController::class, 'store'])
        ->middleware('throttle:exports')
        ->name('exports.store');
    Route::get('settings/exports/{export}', [ExportController::class, 'download'])
        ->whereUuid('export')
        ->middleware('throttle:exports')
        ->name('exports.download');

    // Push notification preferences — a user's own devices, open to everyone.
    Route::get('settings/notifications', [NotificationPreferenceController::class, 'edit'])
        ->name('notifications.edit');
    Route::patch('settings/notifications/devices/{device}', [NotificationPreferenceController::class, 'update'])
        ->name('notifications.devices.update');
    Route::delete('settings/notifications/devices/{device}', [NotificationPreferenceController::class, 'destroy'])
        ->name('notifications.devices.destroy');
    Route::patch('settings/notifications/preferences', [NotificationPreferenceController::class, 'updatePreferences'])
        ->name('notifications.preferences.update');

    // The full inbox history the bell links to.
    Route::get('notifications', [NotificationInboxController::class, 'history'])
        ->middleware('throttle:inbox')
        ->name('notifications.index');

    // The in-app inbox behind the bell. Self-scoped, so open to everyone.
    Route::get('internal/notifications', [NotificationInboxController::class, 'index'])
        ->middleware('throttle:inbox')
        ->name('inbox.index');
    Route::patch('internal/notifications/read', [NotificationInboxController::class, 'markAllRead'])
        ->name('inbox.read-all');
    Route::patch('internal/notifications/{notification}/read', [NotificationInboxController::class, 'markRead'])
        ->name('inbox.read');
    Route::delete('internal/notifications/{notification}', [NotificationInboxController::class, 'destroy'])
        ->name('inbox.destroy');

    // Backups (spatie/laravel-backup) — admin-only via the `read.backups`
    // permission (which only the admin built-in role holds). Kept in the shared
    // settings area rather than a panel prefix.
    Route::middleware('can:read.backups')->group(function (): void {
        Route::get('settings/backups', [BackupController::class, 'edit'])->name('backups.edit');
        Route::get('settings/backups/download', [BackupController::class, 'download'])
            ->middleware('password.confirm')
            ->name('backups.download');
        Route::post('settings/backups/run', [BackupController::class, 'run'])->name('backups.run');
        Route::put('settings/backups/schedule', [BackupController::class, 'updateSchedule'])
            ->middleware('precognitive')
            ->name('backups.schedule.update');
        Route::delete('settings/backups', [BackupController::class, 'destroy'])
            ->middleware('password.confirm')
            ->name('backups.destroy');
    });
});
