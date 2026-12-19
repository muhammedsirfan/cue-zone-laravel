<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\IndustryController;
use App\Http\Controllers\Admin\OfferController;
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
