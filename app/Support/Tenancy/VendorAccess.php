<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Enums\AccessScope;
use App\Enums\ProjectRole;
use App\Enums\VendorPermission;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VendorStaff;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a vendor user may do, from their vendor job role. The Vendor Admin has
 * everything; a staff login without a role has nothing.
 */
final class VendorAccess
{
    public static function scope(User $user, VendorPermission $permission): AccessScope
    {
        if (! $user->isVendorUser()) {
            return AccessScope::None;
        }

        if ($user->hasRole(ProjectRole::VendorAdmin->value)) {
            return AccessScope::All;
        }

        $role = $user->staffProfile?->role;

        return $role === null ? AccessScope::None : $role->scopeFor($permission);
    }

    public static function allows(User $user, VendorPermission $permission, ?Ticket $ticket = null): bool
    {
        return match (self::scope($user, $permission)) {
            AccessScope::All => true,
            AccessScope::Assigned => $ticket instanceof Ticket && $ticket->assigned_to === $user->id,
            AccessScope::None => false,
        };
    }

    public static function authorize(User $user, VendorPermission $permission, ?Ticket $ticket = null): void
    {
        abort_unless(self::allows($user, $permission, $ticket), 403);
    }

    /**
     * Limit a ticket query to what the user may see.
     *
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public static function visibleTickets(Builder $query, User $user): Builder
    {
        return match (self::scope($user, VendorPermission::TicketsView)) {
            AccessScope::All => $query,
            AccessScope::Assigned => $query->where('assigned_to', $user->id),
            AccessScope::None => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * Every permission at once, for the frontend to show or hide actions.
     *
     * @return array<string, string>
     */
    public static function map(User $user): array
    {
        return collect(VendorPermission::cases())
            ->mapWithKeys(fn (VendorPermission $permission): array => [$permission->value => self::scope($user, $permission)->value])
            ->all();
    }

    public static function isVendorAdmin(User $user): bool
    {
        return $user->isVendorUser() && $user->hasRole(ProjectRole::VendorAdmin->value);
    }

    public static function staffCount(): int
    {
        return VendorStaff::query()->count();
    }
}
