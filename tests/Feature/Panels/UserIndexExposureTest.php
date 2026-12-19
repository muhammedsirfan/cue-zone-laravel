<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;

// The index eager-loads permissions so the impersonation check does not N+1.
// Spreading the model would therefore hand every `read.users` holder a complete
// map of the hierarchy that check exists to enforce.

it('ships only the fields the page uses', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(makePanelRole(FoundationRole::Admin->value, FoundationPanel::Admin, true));

    $listed = User::factory()->create();
    $listed->assignRole(makePanelRole('member', FoundationPanel::Admin, false, 10));

    $version = app(HandleInertiaRequests::class)->version(request());

    $rows = $this->actingAs($admin)
        ->get(route('admin.users.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'shared/users/index',
            'X-Inertia-Partial-Data' => 'users',
        ])->assertOk()->json('props.users.rows');

    expect($rows)->not->toBeEmpty();

    $row = collect($rows)->firstWhere('uuid', $listed->uuid);

    expect($row)->not->toBeNull()
        ->and(array_keys($row))->toEqualCanonicalizing([
            'uuid', 'name', 'email', 'status', 'created_at', 'role', 'can_impersonate',
        ]);
});
