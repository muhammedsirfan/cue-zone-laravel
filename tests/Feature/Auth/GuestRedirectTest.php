<?php

declare(strict_types=1);

use App\Support\Auth\GuestRedirect;
use App\Support\Panels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Enums\LoginPanel;

beforeEach(function (): void {
    Panels::registerForTests(...LoginPanel::cases());

    Route::middleware(['web', 'auth'])->group(function (): void {
        Route::get('code-only/area', fn (): string => 'ok');
        Route::get('two-step/area', fn (): string => 'ok');
        Route::get('elsewhere/area', fn (): string => 'ok');
        Route::get('internal/code-only/area', fn (): string => 'ok');
    });
});

it('sends a guest on a panel path to that panel login route', function (): void {
    $this->get('/code-only/area')->assertRedirect(route('login.code'));
    $this->get('/two-step/area')->assertRedirect(route('login'));
    $this->get('/admin/dashboard')->assertRedirect(route('login'));
});

it('sends a guest outside every panel to the login page', function (): void {
    $this->get('/elsewhere/area')->assertRedirect(route('login'));
});

it('matches the panel prefix by whole segment', function (): void {
    expect(GuestRedirect::url(Request::create('/code-only-not/area')))->toBe(route('login'))
        ->and(GuestRedirect::url(Request::create('/code-only')))->toBe(route('login.code'));
});

it('answers the JSON surface with 401 instead of a redirect', function (): void {
    $this->getJson('/internal/code-only/area')->assertUnauthorized();
});

it('sends a revoked session to the panel login route', function (): void {
    $user = loginPanelUser(LoginPanel::CodeOnly);

    $this->actingAs($user)->withSession(['password_hash_web' => 'stale-hash'])
        ->get('/code-only/area')
        ->assertRedirect(route('login.code'));
});
