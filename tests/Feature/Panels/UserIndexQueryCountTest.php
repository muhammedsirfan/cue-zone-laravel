<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// `canImpersonateUser()` compares the actor's permission set against each row's,
// and the user index calls it once per row. A super-admin short-circuits before
// that check, so the cost only appears for a NON-super-admin actor — which is
// exactly the case an index-level eager load has to cover.

/** A role with no permissions, so the comparison is not vacuous. */
function queryCountRole(string $name, int $level, bool $canDelegate = false): Role
{
    foreach (App\Enums\PermissionEnum::all() as $permission) {
        Spatie\Permission\Models\Permission::findOrCreate($permission, 'web');
    }

    $role = Role::findOrCreate($name, 'web');
    $role->forceFill([
        'panel' => FoundationPanel::Admin->value,
        'can_delegate' => $canDelegate,
        'level' => $level,
    ])->save();

    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $role;
}

it('resolves impersonation eligibility without a query per user', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole(queryCountRole('lead', 60, true));
    $actor->givePermissionTo(['impersonate.users', 'read.users']);
    $actor = $actor->fresh();

    $targetRole = queryCountRole('member', 10);

    $measure = function (int $howMany) use ($actor, $targetRole): int {
        User::factory()->count($howMany)->create()->each(fn (User $u): User => $u->assignRole($targetRole));

        // Loaded the way the index loads them.
        $targets = User::query()->with(['roles.permissions', 'permissions'])->latest('id')->limit($howMany)->get();

        DB::flushQueryLog();
        DB::enableQueryLog();
        foreach ($targets as $target) {
            $actor->canImpersonateUser($target);
        }
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $forThree = $measure(3);
    $forTwelve = $measure(12);

    // Four times the rows must not mean four times the queries.
    expect($forTwelve)->toBeLessThanOrEqual($forThree + 2);
});
