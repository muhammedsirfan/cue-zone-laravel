<?php

declare(strict_types=1);

use App\Http\Controllers\ScanController;
use App\Http\Controllers\TrackingController;
use App\Http\Middleware\PrivateLinkHeaders;
use App\Support\Tickets\TicketLinks;
use Illuminate\Support\Facades\Route;

/*
 * Pages reached from a ticket's signed links: the customer's tracking page and
 * the staff-only label scan.
 */
Route::get('t/{token}', [TrackingController::class, 'show'])->where('token', TicketLinks::PATTERN)->middleware(['throttle:60,1', PrivateLinkHeaders::class])->name('tracking.show');
Route::post('t/{token}/decision', [TrackingController::class, 'decide'])->where('token', TicketLinks::PATTERN)->middleware(['throttle:10,1', PrivateLinkHeaders::class])->name('tracking.decision');
Route::post('t/{token}/callback', [TrackingController::class, 'callback'])->where('token', TicketLinks::PATTERN)->middleware(['throttle:5,1', PrivateLinkHeaders::class])->name('tracking.callback');
Route::get('s/{token}', [ScanController::class, 'show'])->middleware(['throttle:60,1', PrivateLinkHeaders::class])->name('scan.show');
