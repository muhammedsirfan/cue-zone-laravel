<?php

declare(strict_types=1);

use App\Http\Controllers\QrController;
use Illuminate\Support\Facades\Route;

/*
 * Pages anyone can open without signing in: what a device's QR sticker points at.
 */
Route::get('q/{token}', [QrController::class, 'show'])->middleware('throttle:60,1')->name('qr.show');
Route::post('q/{token}', [QrController::class, 'verify'])->middleware('throttle:20,1')->name('qr.verify');
Route::post('q/{token}/tickets/{number}/decision', [QrController::class, 'decide'])->middleware('throttle:10,1')->name('qr.decision');
Route::post('q/{token}/tickets/{number}/callback', [QrController::class, 'callback'])->middleware('throttle:5,1')->name('qr.callback');
