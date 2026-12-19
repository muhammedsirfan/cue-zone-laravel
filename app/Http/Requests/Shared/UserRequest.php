<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared;

use App\Contracts\Panel;
use App\Http\Requests\BaseFormRequest;
use App\Models\Role;
use App\Support\Roles;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Shared validation for creating/updating users. The assignable `role` is
 * panel-locked: it must belong to a panel the actor may target (their own, or
 * any for the super-admin), which prevents a delegator from granting a role
 * outside their panel.
 */
abstract class UserRequest extends BaseFormRequest
{
    /**
     * Rule ensuring the submitted role exists and lives in a panel the actor is
     * allowed to assign into. Built-in roles are never assignable through the
     * dashboard (code-only), so only dynamic sub-roles are permitted here.
     */
    protected function roleRule(): Exists
    {
        return Rule::exists('roles', 'name')
            ->whereIn('panel', $this->targetablePanelValues())
            ->whereNotIn('name', Roles::values());
    }

    /** A user of a panel that signs in with an emailed code is created without a password. */
    protected function roleHasNoPassword(): bool
    {
        $panel = Role::query()->where('name', $this->string('role')->toString())->first()?->getAttribute('panel');

        return $panel instanceof Panel && ! $panel->loginMethod()->usesPassword();
    }

    /**
     * @return list<string>
     */
    protected function targetablePanelValues(): array
    {
        return array_map(
            static fn (Panel $panel): string => $panel->value,
            $this->user()->targetablePanels(),
        );
    }
}
