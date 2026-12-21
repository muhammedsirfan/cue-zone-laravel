<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\StaffApiController;
use App\Http\Controllers\Vendor\TicketPhotoController;
use App\Http\Middleware\RequireVendorStaff;
use App\Http\Middleware\SetVendorContext;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.staff.')->middleware([
    'auth:sanctum', 'customer.not', 'staff.active', 'throttle:staff-api',
    SetVendorContext::class, RequireVendorStaff::class,
])->controller(StaffApiController::class)->group(function (): void {
    Route::get('me', 'me')->name('me');
    Route::get('dashboard', 'dashboard')->name('dashboard');
    Route::get('stages', 'stages')->name('stages');
    Route::get('service-types', 'types')->name('types');
    Route::get('technicians', 'technicians')->name('technicians');
    Route::get('search', 'index')->name('search');
    Route::get('customers/lookup', 'lookup')->name('lookup');
    Route::get('scan/{token}', 'scan')->name('scan');
    Route::post('photos/upload', 'upload')->middleware('throttle:20,1')->name('upload');
    Route::post('photos/{ticket}/confirm', 'photos')->name('confirm');
    Route::get('tickets', 'index')->name('index');
    Route::post('tickets', 'store')->name('store');
    Route::prefix('tickets/{ticket}')->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::get('moves', 'moves')->name('moves');
        Route::get('timeline', 'timeline')->name('timeline');
        Route::post('transition', 'transition')->name('transition');
        Route::post('assign', 'assign')->name('assign');
        Route::post('notes', 'note')->name('note');
        Route::post('hold', 'hold')->name('hold');
        Route::delete('hold', 'release')->name('release');
        Route::post('records/{type}', 'record')->whereIn('type', ['inspection', 'estimate', 'approval', 'repair', 'test', 'handover'])->name('record');
        Route::post('photos', 'photos')->name('photos');
        Route::get('photos/{photo}', [TicketPhotoController::class, 'show'])->name('photo');
        Route::post('handover/check', 'check')->name('check');
    });
    Route::post('issues/client', [OperationsController::class, 'report'])->middleware('throttle:10,1')->name('issues');
});

Route::prefix('v1/agent')->name('agent.')
    ->middleware(['throttle:120,1', \App\Http\Middleware\AuthenticateVoiceAgent::class])
    ->controller(\App\Http\Controllers\AgentController::class)->group(function (): void {
        Route::get('config', 'config')->name('config');
        Route::post('lookup', 'lookup')->name('lookup');
        Route::post('calls', 'start')->name('start');
        Route::patch('calls/{id}', 'end')->whereUuid('id')->name('end');
        Route::post('tickets/{number}/notes', 'note')->name('note');
        Route::post('tickets/{number}/callbacks', 'callback')->name('callback');
    });
