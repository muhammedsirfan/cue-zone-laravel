<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\IndustryController;
use App\Http\Controllers\Admin\OfferController;
use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\VendorController;
use App\Http\Controllers\Admin\VendorPaymentController;
use Illuminate\Support\Facades\Route;

/*
 * This project's admin routes. The foundation declares its own group with the
 * same prefix in routes/foundation/admin.php; the two compose.
 *
 * Register custom routes BEFORE the matching resource route, or the resource's
 * wildcard swallows them.
 */
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'panel:admin'])
    ->group(function (): void {
        // `admin.dashboard` is a contract: FoundationPanel::Admin->home() names
        // it, so login has somewhere to land. Keep the name if you replace the
        // page.
        Route::middleware(\App\Http\Middleware\RequireOperationsAdmin::class)->controller(OperationsController::class)->group(function (): void {
            Route::get('billing', 'billing')->name('billing');
            Route::get('activity', 'activity')->name('activity');
            Route::get('issues', 'issues')->name('issues');
            Route::post('issues/{id}/resolve', 'resolve')->whereNumber('id')->name('issues.resolve');
            Route::get('voice', 'voice')->name('voice');
            Route::get('system', 'system')->name('system');
        });
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('industries', IndustryController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('precognitive');
        Route::resource('plans', PlanController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('precognitive');
        Route::resource('offers', OfferController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('precognitive');

        Route::patch('vendors/{vendor}/suspend', [VendorController::class, 'suspend'])->name('vendors.suspend');
        Route::patch('vendors/{vendor}/reactivate', [VendorController::class, 'reactivate'])->name('vendors.reactivate');
        Route::post('vendors/{vendor}/payments', [VendorPaymentController::class, 'store'])->middleware('precognitive')->name('vendors.payments.store');
        Route::get('vendors/{vendor}/payments/{payment}/receipt', [VendorController::class, 'receipt'])->name('vendors.payments.receipt');
        Route::resource('vendors', VendorController::class)->only(['index', 'create', 'store', 'show', 'update'])->middleware('precognitive');
    });

Route::prefix('admin/vendors/{vendor}/invite')->middleware(['auth', 'panel:admin', \App\Http\Middleware\RequireOperationsAdmin::class])
    ->controller(\App\Http\Controllers\Admin\InvitationController::class)->group(function (): void {
        Route::get('/', 'show')->name('admin.invite');
        Route::post('/', 'issue')->middleware('throttle:6,1')->name('admin.invite.issue');
    });

Route::prefix('admin/price-bands')->middleware(['auth', 'panel:admin', \App\Http\Middleware\RequireOperationsAdmin::class])
    ->controller(\App\Http\Controllers\Admin\PriceBandController::class)->group(function (): void {
        Route::get('/', 'index')->name('admin.bands');
        Route::put('{plan}', 'update')->name('admin.bands.update');
    });

Route::prefix('admin/vendors/{vendor}/subscription')->middleware(['auth', 'panel:admin', \App\Http\Middleware\RequireOperationsAdmin::class])
    ->controller(\App\Http\Controllers\Admin\SubscriptionToolsController::class)->group(function (): void {
        Route::get('/', 'show')->name('admin.subscription-tools');
        Route::post('/', 'update')->name('admin.subscription-tools.update');
    });

Route::prefix('admin/business-defaults')->middleware(['auth', 'panel:admin', \App\Http\Middleware\RequireOperationsAdmin::class])
    ->controller(\App\Http\Controllers\Admin\StarterController::class)->group(function (): void {
        Route::get('/', 'index')->name('admin.starters');
        Route::put('{industry}', 'save')->name('admin.starters.save');
    });
