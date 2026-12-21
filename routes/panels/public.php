<?php

declare(strict_types=1);

use App\Http\Controllers\BookingController;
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

Route::get('w/{vendor:slug}', [BookingController::class, 'login'])->middleware('guest')->name('shop.login');
Route::get('b/{vendor:slug}', [BookingController::class, 'create'])->middleware('throttle:60,1')->name('booking.create');
Route::post('b/{vendor:slug}', [BookingController::class, 'store'])->middleware('throttle:6,1')->name('booking.store');

Route::match(['get', 'post'], 't/{token}/chat', [\App\Http\Controllers\TicketMessageController::class, 'customer'])
    ->where('token', TicketLinks::PATTERN)->middleware(['throttle:20,1', PrivateLinkHeaders::class])->name('tracking.chat');

Route::middleware(['guest', 'throttle:10,1', PrivateLinkHeaders::class])
    ->controller(\App\Http\Controllers\Admin\InvitationController::class)->group(function (): void {
        Route::get('invitation/{token}', 'form')->name('invitation.show');
        Route::post('invitation/{token}', 'accept')->name('invitation.accept');
    });

Route::post('track', [\App\Http\Controllers\EntryController::class, 'track'])->middleware('throttle:15,1')->name('front.track');
Route::post('book', [\App\Http\Controllers\EntryController::class, 'book'])->middleware('throttle:15,1')->name('front.book');

Route::prefix('t/{token}/assistant')->where(['token' => TicketLinks::PATTERN])
    ->middleware([PrivateLinkHeaders::class, 'throttle:45,1'])
    ->controller(\App\Http\Controllers\WebAssistantController::class)->group(function (): void {
        Route::get('/', 'handle')->name('assistant.open');
        Route::post('{action}', 'handle')->whereIn('action', ['chat', 'start', 'end', 'callback'])->name('assistant.action');
    });

Route::post('b/{vendor:slug}/call/{action}', [BookingController::class, 'call'])->whereIn('action', ['start', 'end'])
    ->middleware(['throttle:8,1', PrivateLinkHeaders::class])->name('booking.call');
