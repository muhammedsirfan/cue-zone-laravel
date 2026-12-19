<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia;

// The dashboard is this project's own page, so its test lives here rather than
// in the foundation suite. Repoint it when you repoint the dashboard.

test('guests are redirected to the login page', function (): void {
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
});

test('admin-panel users can visit the dashboard', function (): void {
    actingAsAdmin();

    $this->get(route('admin.dashboard'))->assertOk();
});

test('the dashboard defers its stats and chart into separate groups', function (): void {
    actingAsAdmin();
    User::factory()->count(2)->create();

    $this->get(route('admin.dashboard'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('admin/dashboard/index')
            // The shell renders first: neither prop is in the initial payload.
            ->missing('stats')
            ->missing('usersTrend')
            // Separate groups, so the client fetches them as two parallel
            // requests rather than waiting on one serial batch.
            ->loadDeferredProps('stats', fn (AssertableInertia $deferred): AssertableInertia => $deferred
                ->where('stats.vendors', 0)
                ->missing('usersTrend'))
            ->loadDeferredProps('charts', fn (AssertableInertia $deferred): AssertableInertia => $deferred
                ->has('usersTrend', 7)
                ->missing('stats')));
});
