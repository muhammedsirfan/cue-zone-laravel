<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Entities;

enum PermissionEnum: string
{
    /**
     * Every permission name the app defines (entity × action).
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $permissions = [];

        foreach (Entities::all() as $entity) {
            foreach ($entity->actions() as $action) {
                $permissions[] = "{$action->value}.{$entity->value}";
            }
        }

        return $permissions;
    }

    /**
     * The permission names a main user may grant to a sub-role. All actions of a
     * delegatable entity, PLUS `impersonate.users` — the one Users action that is
     * delegatable even though the Users entity is management-only. Combined with
     * de-escalation in {@see \App\Models\User::assignablePermissionIds()}, a
     * sub-role can only ever receive permissions its creator both holds and may
     * delegate.
     *
     * @return list<string>
     */
    public static function delegatable(): array
    {
        $permissions = [];

        foreach (Entities::all() as $entity) {
            if (! $entity->isDelegatable()) {
                continue;
            }

            foreach ($entity->actions() as $action) {
                $permissions[] = "{$action->value}.{$entity->value}";
            }
        }

        $permissions[] = FoundationEntity::Users->key(ActionEnum::Impersonate);

        return $permissions;
    }
}
