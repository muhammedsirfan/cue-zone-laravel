<?php

declare(strict_types=1);

use App\Support\Panels;
use Illuminate\Support\Facades\Route;

// The foundation owns routes/foundation/*; the project owns routes/web.php and
// routes/panels/*. These are the route names each half promises the other.

it('gives every panel a landing route', function (): void {
    // PanelEnum::home() names a route the project's panel file must declare;
    // without it, login redirects into a route that does not exist.
    foreach (Panels::all() as $panel) {
        expect(Route::has($panel->home()))->toBeTrue("Missing landing route [{$panel->home()}]");
    }
});

it('mounts the foundation admin surface', function (): void {
    foreach ([
        'admin.roles.index',
        'admin.users.index',
        'admin.notifications.index',
        'admin.devices.index',
        'admin.audits.index',
    ] as $name) {
        expect(Route::has($name))->toBeTrue("Missing foundation route [{$name}]");
    }
});

it('mounts the shared settings and auth surface', function (): void {
    foreach ([
        'login',
        'logout',
        'profile.edit',
        'password.edit',
        'backups.edit',
        'inbox.index',
    ] as $name) {
        expect(Route::has($name))->toBeTrue("Missing shared route [{$name}]");
    }
});

it('never exposes an unprefixed dashboard', function (): void {
    // Every dashboard belongs to a panel; a bare /dashboard would bypass the
    // panel middleware that scopes what a user may see.
    expect(Route::has('dashboard'))->toBeFalse();
});

it('mounts the customer API surface the mobile app consumes', function (): void {
    foreach ([
        'api.v1.customer.auth.login',
        'api.v1.customer.auth.logout',
        'api.v1.customer.auth.logout-all',
        'api.v1.customer.auth.tokens.index',
        'api.v1.customer.auth.tokens.destroy',
        'api.v1.customer.auth.forgot-password',
        'api.v1.customer.auth.reset-password',
        'api.v1.customer.me.show',
        'api.v1.customer.me.update',
        'api.v1.customer.me.password',
        'api.v1.customer.me.destroy',
        'api.v1.customer.notifications.index',
        'api.v1.customer.notifications.read',
        'api.v1.customer.notifications.read-all',
        'api.v1.customer.notifications.destroy',
        'api.v1.customer.devices.index',
        'api.v1.customer.devices.store',
        'api.v1.customer.devices.destroy',
        'api.v1.app.status',
        'customer.password.reset',
        'customer.password.store',
    ] as $name) {
        expect(Route::has($name))->toBeTrue("Missing customer API route [{$name}]");
    }
});
