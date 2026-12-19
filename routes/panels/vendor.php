<?php

declare(strict_types=1);

use App\Http\Controllers\Vendor\CallbackController;
use App\Http\Controllers\Vendor\CustomerController;
use App\Http\Controllers\Vendor\DashboardController;
use App\Http\Controllers\Vendor\ReportController;
use App\Http\Controllers\Vendor\RoleController;
use App\Http\Controllers\Vendor\ServiceTypeController;
use App\Http\Controllers\Vendor\SettingsController;
use App\Http\Controllers\Vendor\StaffController;
use App\Http\Controllers\Vendor\SubscriptionController;
use App\Http\Controllers\Vendor\TicketController;
use App\Http\Controllers\Vendor\TicketPhotoController;
use Illuminate\Support\Facades\Route;

/*
 * The Vendor App: one service centre's workspace. Every query here runs inside
 * that vendor's context (SetVendorContext + the BelongsToVendor scope), so a
 * route-bound ticket or customer of another vendor is a 404.
 */
Route::prefix('vendor')
    ->name('vendor.')
    ->middleware(['auth', 'panel:vendor'])
    ->group(function (): void {
        // `vendor.dashboard` is a contract: ProjectPanel::Vendor->home() names it.
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // Ticketing: what each person may do comes from their vendor role.
        Route::get('customers/lookup', [CustomerController::class, 'lookup'])->name('customers.lookup');
        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::put('customers/{customer}', [CustomerController::class, 'update'])->middleware('precognitive')->name('customers.update');

        Route::get('callbacks', [CallbackController::class, 'index'])->name('callbacks.index');
        Route::post('callbacks/{callback}/done', [CallbackController::class, 'done'])->name('callbacks.done');

        Route::get('tickets/board', [TicketController::class, 'board'])->name('tickets.board');
        // Every route an XForm posts to needs `precognitive`, or validating as the
        // user types runs the action and saves it.
        Route::post('tickets/{ticket}/transition', [TicketController::class, 'transition'])->middleware('precognitive')->name('tickets.transition');
        Route::post('tickets/{ticket}/records/{type}', [TicketController::class, 'record'])
            ->whereIn('type', ['inspection', 'estimate', 'approval', 'repair', 'test', 'handover'])->middleware('precognitive')->name('tickets.record');
        Route::post('tickets/{ticket}/hold', [TicketController::class, 'hold'])->middleware('precognitive')->name('tickets.hold');
        Route::delete('tickets/{ticket}/hold', [TicketController::class, 'release'])->name('tickets.release');
        Route::post('tickets/{ticket}/assign', [TicketController::class, 'assign'])->middleware('precognitive')->name('tickets.assign');
        Route::get('tickets/{ticket}/receipt', [TicketController::class, 'receipt'])->name('tickets.receipt');
        Route::get('tickets/{ticket}/label', [TicketController::class, 'label'])->name('tickets.label');
        Route::post('tickets/{ticket}/items', [TicketController::class, 'storeItem'])->middleware('precognitive')->name('tickets.items.store');
        Route::put('tickets/{ticket}/items/{item}', [TicketController::class, 'updateItem'])->middleware('precognitive')->name('tickets.items.update');
        Route::delete('tickets/{ticket}/items/{item}', [TicketController::class, 'destroyItem'])->name('tickets.items.destroy');
        Route::put('tickets/{ticket}/fields', [TicketController::class, 'updateFields'])->middleware('precognitive')->name('tickets.fields');
        Route::post('tickets/{ticket}/notes', [TicketController::class, 'note'])->middleware('precognitive')->name('tickets.note');
        Route::post('tickets/{ticket}/photos', [TicketPhotoController::class, 'store'])->middleware('precognitive')->name('tickets.photos.store');
        Route::get('tickets/{ticket}/photos/{photo}', [TicketPhotoController::class, 'show'])->name('tickets.photos.show');
        Route::delete('tickets/{ticket}/photos/{photo}', [TicketPhotoController::class, 'destroy'])->name('tickets.photos.destroy');
        Route::resource('tickets', TicketController::class)->only(['index', 'create', 'store', 'show'])->middleware('precognitive');

        // Shop setup and billing are the Vendor Admin's business, not their staff's.
        Route::middleware('can:manage.vendor-setup')->group(function (): void {
            Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
            Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');

            Route::get('subscription', [SubscriptionController::class, 'show'])->name('subscription');
            Route::post('subscription/pay', [SubscriptionController::class, 'pay'])->name('subscription.pay');
            Route::get('subscription/return', [SubscriptionController::class, 'paid'])->name('subscription.return');
            Route::get('subscription/payments/{payment}/receipt', [SubscriptionController::class, 'receipt'])->name('subscription.receipt');

            Route::get('settings/branding', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('settings/branding', [SettingsController::class, 'update'])->middleware('precognitive')->name('settings.update');

            Route::resource('service-types', ServiceTypeController::class)->except(['show', 'destroy'])->parameters(['service-types' => 'serviceType'])->middleware('precognitive');
            Route::resource('roles', RoleController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('precognitive');
            Route::resource('staff', StaffController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['staff' => 'staff'])->middleware('precognitive');
        });
    });
