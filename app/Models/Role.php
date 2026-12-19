<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\AsPanel;
use App\Contracts\Panel;
use App\Contracts\Role as RoleContract;
use App\Support\Roles;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Application role model. Extends Spatie's role with a public `uuid` so routes
 * expose the uuid (via {@see HasUuid::getRouteKeyName()}) instead of the raw id,
 * a `panel` the role belongs to, and a `can_delegate` flag controlling whether
 * holders may manage roles/users within their panel.
 *
 * Auditable, so renames and `level` changes are recorded. The permission grants
 * themselves are pivot writes that fire no model events — those are audited
 * separately by {@see \App\Listeners\LogPrivilegeChange}.
 *
 * @mixin IdeHelperRole
 */
final class Role extends SpatieRole implements AuditableContract
{
    use Auditable, HasUuid;

    /**
     * Whether this is a built-in role (defined in {@see RoleContract}). System
     * roles have static permissions and cannot be edited or deleted via the UI.
     */
    public function isSystem(): bool
    {
        return Roles::tryFrom($this->name) instanceof RoleContract;
    }

    /**
     * The permission names the super-admin may toggle on a built-in role, or
     * null when the role is a sub-role or has no editable part.
     *
     * @return list<string>|null
     */
    public function editablePart(): ?array
    {
        $builtIn = Roles::tryFrom($this->name);

        return $builtIn instanceof RoleContract ? Roles::editablePart($builtIn) : null;
    }

    /**
     * Whether holders of this role may create/manage roles & users within their
     * own panel (still bounded by the de-escalation rule in the policies).
     */
    public function isDelegatable(): bool
    {
        return (bool) $this->can_delegate;
    }

    /**
     * Nullable because callers pass `$user->panel()`, which returns null when the
     * stored value no longer matches a defined panel (AsPanel::get is deliberately
     * lenient). A null panel must yield no roles rather than a TypeError.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function forPanel(Builder $query, ?Panel $panel): Builder
    {
        return $panel instanceof Panel
            ? $query->where('panel', $panel->value)
            : $query->whereRaw('1 = 0');
    }

    /**
     * Exclude built-in (system) roles — the editable roles UI only manages
     * dynamically-created sub-roles.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function notSystem(Builder $query): Builder
    {
        return $query->whereNotIn('name', Roles::values());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'panel' => AsPanel::class,
            'can_delegate' => 'boolean',
            'level' => 'integer',
        ];
    }
}
