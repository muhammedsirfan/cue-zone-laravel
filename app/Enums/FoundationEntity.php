<?php

declare(strict_types=1);

namespace App\Enums;

use App\Contracts\Entity;
use App\Enums\Concerns\HasPermissionKey;

/**
 * Entities the foundation ships. A project adds its own to
 * {@see ProjectEntity}; both are resolved together by {@see \App\Support\Entities}.
 */
enum FoundationEntity: string implements Entity
{
    use HasPermissionKey;

    case Roles = 'roles';
    case Users = 'users';
    case Backups = 'backups';
    case Notifications = 'notifications';
    case Devices = 'devices';
    case Dashboard = 'dashboard';
    /**
     * The personal settings area. Delegatable and granted per role, because the
     * section is not the same surface for every holder — Backups only appears
     * for `read.backups`, and a project adds its own panes beside them.
     *
     * Gates the NAV ENTRY, not the pages. `settings/profile`, `password`,
     * `appearance` and `notifications` are self-service over the holder's own
     * account and stay reachable behind `auth` alone, so revoking this can never
     * strand someone with no way to change their own password. Everything under
     * settings that exposes more than the holder's own record carries its own
     * server-side gate (see `settings/backups`).
     */
    case Settings = 'settings';
    case Audits = 'audits';
    /**
     * Extension point: `manage.system` is seeded and held by the super-admin but
     * is not checked anywhere yet. Pair it with `GateHelper::manage()` when you
     * add a system-settings surface. It is not delegatable, so it never appears
     * in a sub-role's permission matrix.
     */
    case System = 'system';

    /**
     * @return list<ActionEnum>
     */
    public function actions(): array
    {
        return match ($this) {
            self::Dashboard, self::Settings => [ActionEnum::Access],
            self::System => [ActionEnum::Manage],
            // Users additionally expose the impersonate capability. Unlike the
            // other Users actions (management-only), `impersonate.users` IS
            // delegatable to sub-roles — see {@see PermissionEnum::delegatable()}.
            self::Users => [...ActionEnum::common(), ActionEnum::Impersonate],
            // Devices are registered by clients, so there is no create capability.
            self::Devices => [ActionEnum::Read, ActionEnum::Update, ActionEnum::Delete],
            // The audit trail is append-only and read by reviewers; nothing in
            // the app may create, edit or delete a record of what happened.
            self::Audits => [ActionEnum::Read],
            default => ActionEnum::common(),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Audits => 'Audit log',
            default => ucfirst($this->value),
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::Dashboard, self::Settings => 'General',
            self::Users, self::Roles, self::Audits => 'Access control',
            self::Notifications, self::Devices => 'Engagement',
            self::Backups, self::System => 'System',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Dashboard => 'Open the dashboard and its figures.',
            self::Settings => 'See Settings in the navigation. Profile and password stay reachable without it.',
            self::Users => 'Manage user accounts, and sign in as another user.',
            self::Roles => 'Create roles and choose what each one may do.',
            self::Audits => 'Read who changed what, and when.',
            self::Notifications => 'Write and send notification campaigns.',
            self::Devices => 'See and remove devices registered for push.',
            self::Backups => 'Run, download and delete backups, and set the schedule.',
            self::System => 'Full system administration.',
        };
    }

    public function isDelegatable(): bool
    {
        return match ($this) {
            self::Dashboard, self::Settings => true,
            default => false,
        };
    }
}
