<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Models\Subscription;
use App\Models\User;
use App\Models\VendorRole;
use App\Support\Tenancy\VendorContext;
use Illuminate\Validation\ValidationException;

/** The current vendor's plan limits on users and roles (SRS FR-PL-1). */
final class PlanLimits
{
    /**
     * @return array{used: int, max: ?int}
     */
    public static function users(): array
    {
        return ['used' => User::query()->where('vendor_id', self::vendorId())->where('status', 1)->count(), 'max' => self::plan()?->max_users];
    }

    /**
     * @return array{used: int, max: ?int}
     */
    public static function roles(): array
    {
        return ['used' => VendorRole::query()->count(), 'max' => self::plan()?->max_roles];
    }

    public static function ensureRoomForUser(): void
    {
        $users = self::users();

        if ($users['max'] !== null && $users['used'] >= $users['max']) {
            throw ValidationException::withMessages(['email' => "Your plan allows {$users['max']} users. Ask QUE ZONE to upgrade your plan to add more."]);
        }
    }

    public static function ensureRoomForRole(): void
    {
        $roles = self::roles();

        if ($roles['max'] !== null && $roles['used'] >= $roles['max']) {
            throw ValidationException::withMessages(['name' => "Your plan allows {$roles['max']} roles. Ask QUE ZONE to upgrade your plan to add more."]);
        }
    }

    private static function plan(): ?\App\Models\Plan
    {
        return Subscription::query()->where('vendor_id', self::vendorId())->with('plan')->first()?->plan;
    }

    private static function vendorId(): ?int
    {
        return app(VendorContext::class)->id();
    }
}
