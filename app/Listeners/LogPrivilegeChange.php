<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Support\Audit\SecurityAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Spatie\Permission\Contracts\Permission as PermissionContract;
use Spatie\Permission\Contracts\Role as RoleContract;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;

/**
 * Audits every role and permission grant or revocation.
 *
 * These are pivot writes (`model_has_roles`, `role_has_permissions`), so they
 * fire no Eloquent model events and are invisible to the normal audit trail —
 * which would leave privilege escalation, the single most audit-worthy change
 * in a role-based app, unrecorded. Requires `permission.events_enabled`.
 */
final class LogPrivilegeChange
{
    public function handleRoleAttached(RoleAttachedEvent $event): void
    {
        $this->record('roles.granted', $event->model, $event->rolesOrIds, RoleContract::class);
    }

    public function handleRoleDetached(RoleDetachedEvent $event): void
    {
        $this->record('roles.revoked', $event->model, $event->rolesOrIds, RoleContract::class);
    }

    public function handlePermissionAttached(PermissionAttachedEvent $event): void
    {
        $this->record('permissions.granted', $event->model, $event->permissionsOrIds, PermissionContract::class);
    }

    public function handlePermissionDetached(PermissionDetachedEvent $event): void
    {
        $this->record('permissions.revoked', $event->model, $event->permissionsOrIds, PermissionContract::class);
    }

    /**
     * @param  class-string  $contract
     */
    private function record(string $event, Model $subject, mixed $subjects, string $contract): void
    {
        $names = $this->resolveNames($subjects, $contract);

        if ($names === []) {
            return;
        }

        SecurityAudit::record($event, $subject, [
            'names' => $names,
            'subject' => $subject::class,
        ]);
    }

    /**
     * Spatie passes ids, models, or a collection of either depending on the call
     * site, so normalise to names — the only form that stays meaningful in a
     * trail after the row itself is gone.
     *
     * @param  class-string  $contract
     * @return list<string>
     */
    private function resolveNames(mixed $subjects, string $contract): array
    {
        $items = match (true) {
            $subjects instanceof Collection => $subjects->all(),
            is_array($subjects) => $subjects,
            default => [$subjects],
        };

        $ids = [];
        $names = [];

        foreach ($items as $item) {
            if ($item instanceof $contract) {
                $names[] = (string) $item->name;

                continue;
            }

            if (is_int($item) || is_string($item)) {
                $ids[] = $item;
            }
        }

        if ($ids !== []) {
            $names = array_merge($names, app($contract)::query()
                ->whereKey($ids)
                ->pluck('name')
                ->map(static fn (mixed $name): string => (string) $name)
                ->all());
        }

        return array_values(array_unique($names));
    }
}
