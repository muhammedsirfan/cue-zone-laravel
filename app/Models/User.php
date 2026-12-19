<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Panel;
use App\Contracts\PersonalDataSubject;
use App\Contracts\Role as RoleContract;
use App\Enums\ActionEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\FoundationEntity;
use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Enums\LoginMethod;
use App\Enums\NotificationCategoryEnum;
use App\Enums\PermissionEnum;
use App\Enums\StatusEnum;
use App\Notifications\StaffResetPassword;
use App\Support\DisplayTime;
use App\Support\Notifications\TopicSubscriber;
use App\Support\Panels;
use App\Support\Roles;
use App\Traits\HasStatus;
use App\Traits\HasUuid;
use DateTimeZone;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Lab404\Impersonate\Models\Impersonate;
use Laravel\Sanctum\HasApiTokens;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use SensitiveParameter;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Traits\HasRoles;
use Throwable;

/**
 * @mixin IdeHelperUser
 */
#[Fillable([
    'name',
    'email',
    'password',
    'status',
    'locale',
])]
#[Hidden([
    'password',
    'remember_token',
])]
final class User extends Authenticatable implements AuditableContract, HasLocalePreference, PersonalDataSubject
{
    use Auditable, HasApiTokens, HasFactory, HasRoles, HasStatus, HasUuid, Impersonate, Notifiable, SoftDeletes;

    /**
     * Attributes kept out of the audit trail.
     *
     * `$hidden` does NOT apply to auditing unless `audit.strict` is on, so
     * without this every password change would write the bcrypt hash into
     * `audits.old_values`/`new_values`, which is kept for up to a year.
     *
     * `erased_at` is excluded because erasure writes it while scrubbing the very
     * rows an audit of that write would land in.
     *
     * @var list<string>
     */
    protected $auditExclude = [
        'password',
        'remember_token',
        // Repeated from config/audit.php `exclude`, because a model-level list
        // REPLACES the global one rather than merging with it. None of these
        // columns exists yet; if one is ever added, it must not start life
        // un-excluded on this model.
        'two_factor_secret',
        'two_factor_recovery_codes',
        'api_token',
        'erased_at',
        'locale',
    ];

    /**
     * Memoised result of {@see assignablePermissionIds()}.
     *
     * @var Collection<int, int>|null
     */
    private ?Collection $assignablePermissionIds = null;

    /**
     * The language mail and notifications to this user are written in. Falls
     * back to the app default, not the active locale, so a send during someone
     * else's request does not follow that request's language.
     */
    public function preferredLocale(): string
    {
        return in_array($this->locale, config('app.locales'), true) ? $this->locale : (string) config('app.default_locale');
    }

    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new StaffResetPassword($token));
    }

    /**
     * @return HasMany<UserDevice, $this>
     */
    /**
     * The vendor this user works for; null for platform (Super Admin) users.
     *
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOne<VendorStaff, $this>
     */
    public function staffProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(VendorStaff::class);
    }

    public function isVendorUser(): bool
    {
        return ($this->getAttributes()['vendor_id'] ?? null) !== null;
    }

    /** Platform users have no vendor to block them; a vendor user needs an active vendor. */
    public function vendorAllowsSignIn(): bool
    {
        return ! $this->isVendorUser() || $this->vendor?->status->allowsSignIn() === true;
    }

    /**
     * @return HasMany<UserDevice, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    /**
     * @return HasMany<UserNotificationPreference, $this>
     */
    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(UserNotificationPreference::class);
    }

    /**
     * The timezone to render dates in when writing TO this user rather than
     * showing them a page — email, mainly, where there is no browser to do the
     * conversion.
     *
     * Taken from their most recently used device, which already records the
     * zone at registration. Falls back to the display zone, so a user who
     * has never registered a device still gets a sensible time rather than none.
     */
    public function timezone(): string
    {
        $zone = $this->devices()
            ->whereNotNull('timezone')
            ->latest('last_used_at')
            ->value('timezone');

        if (! is_string($zone) || $zone === '') {
            return DisplayTime::name();
        }

        try {
            new DateTimeZone($zone);
        } catch (Throwable) {
            // A device can report anything; never let it reach a formatter.
            return DisplayTime::name();
        }

        return $zone;
    }

    /**
     * Tokens for the FCM channel, so `$user->notify(new PushNotification(...))`
     * reaches every device the user has not muted.
     *
     * @return array<int, string>
     */
    public function routeNotificationForFcm(): array
    {
        return $this->devices()->pushable()->pluck('token')->all();
    }

    /**
     * The panel this user experiences, derived from their single role. Returns
     * null if the user has no role (should not happen for seeded users, but the
     * login redirect guards against it).
     */
    public function panel(): ?Panel
    {
        return $this->roles->first()?->panel;
    }

    /**
     * Whether this user may recover their password over email. Admin-panel users
     * are excluded: their passwords are set for them from the users module by
     * another main user, so the self-service flow never mails them a link
     * ({@see \App\Http\Controllers\Auth\PasswordResetLinkController}). So are
     * users of a panel that signs in with an emailed code: they have no password.
     */
    public function canResetPasswordByEmail(): bool
    {
        return $this->panel() !== FoundationPanel::Admin && $this->loginMethod()->usesPassword();
    }

    /** A user without a panel (no role) signs in with a password. */
    public function loginMethod(): LoginMethod
    {
        return $this->panel()?->loginMethod() ?? LoginMethod::Password;
    }

    /**
     * The named route this user lands on after login, derived from their panel.
     * Falls back to the profile page (open to every authenticated user) so a
     * role-less user — or a sub-user without `access.dashboard`, which the
     * dashboard controllers now enforce — is never redirected into a page they'd
     * be 403'd from.
     */
    public function homeRoute(): string
    {
        $panel = $this->panel();

        if (! $panel instanceof Panel || ! $this->can(FoundationEntity::Dashboard->key(ActionEnum::Access))) {
            return 'profile.edit';
        }

        return $panel->home();
    }

    /**
     * The super-user. Short-circuits every permission check via `Gate::before`
     * (see {@see \App\Providers\FoundationServiceProvider::boot()}), so it implicitly
     * holds all permissions and can act across every panel.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole(FoundationRole::Admin->value);
    }

    /**
     * A "main" user holds a built-in role ({@see RoleContract}). Only main users may
     * access the roles/users management surface; sub-users (dynamic sub-roles)
     * never can.
     */
    public function isMainUser(): bool
    {
        $role = $this->roles->first()?->name;

        return $role !== null && Roles::tryFrom($role) instanceof RoleContract;
    }

    /**
     * Whether this user may manage roles/users within their panel — i.e. their
     * role is flagged `can_delegate`. Actual grants are still bounded by the
     * de-escalation rule enforced in the policies/form requests.
     */
    public function canDelegate(): bool
    {
        return $this->isSuperAdmin() || (bool) $this->roles->first()?->isDelegatable();
    }

    /**
     * This user's rank in the impersonation hierarchy, taken from their single
     * role (0 for a role-less user). A user may only impersonate users ranked
     * strictly below them — see {@see self::canImpersonateUser()}.
     */
    public function roleLevel(): int
    {
        return (int) ($this->roles->first()?->level ?? 0);
    }

    /**
     * Whether this user may impersonate the given target. Every rule is required
     * unless the actor is the super-admin (who may impersonate any impersonatable
     * user): the target must be impersonatable, the actor must never already be
     * impersonating, and — for non-super-admins — must hold the
     * `impersonate.users` permission, share the target's panel, outrank them, and
     * already hold everything the target can do.
     */
    public function canImpersonateUser(self $target): bool
    {
        if ($this->is($target) || $this->isImpersonated()) {
            return false;
        }

        if (! $target->canBeImpersonated()) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->canImpersonate()
            && $this->panel() === $target->panel()
            && $this->roleLevel() > $target->roleLevel()
            && $this->holdsEveryAuthorityOf($target);
    }

    /**
     * Trait override: whether this user is allowed to impersonate at all — i.e.
     * holds the `impersonate.users` permission (the super-admin passes via
     * `Gate::before`). Target-specific rules live in {@see self::canImpersonateUser()}.
     */
    public function canImpersonate(): bool
    {
        return $this->can(FoundationEntity::Users->key(ActionEnum::Impersonate));
    }

    /**
     * Whether this account may hold a session or an API token right now.
     *
     * The single definition of "active" for staff: enabled and not erased. The
     * web middleware ({@see \App\Http\Middleware\EnsureUserIsActive}) and the API
     * middleware ({@see \App\Http\Middleware\EnsureStaffIsActive}) both call it.
     */
    public function isAccountActive(): bool
    {
        // Read the raw attribute: a freshly created model (factory, `create()`) has
        // no `erased_at` key until refreshed, and strict mode throws on a missing one.
        // A vendor user is also locked out while their vendor is suspended or
        // deactivated (SRS FR-SEC-2), which ends their session on the next request.
        return $this->status === StatusEnum::Enabled->value
            && ($this->getAttributes()['erased_at'] ?? null) === null
            && $this->vendorAllowsSignIn();
    }

    /**
     * Deletes every personal access token of this user.
     *
     * Called when the account stops being active. Re-enabling never brings a
     * token back: the rows are gone, so the user signs in again.
     */
    public function revokeApiTokens(): void
    {
        $this->tokens()->delete();
    }

    /**
     * Trait override: whether this user may be impersonated. The super-admin is
     * never a target, and only active users can be impersonated.
     */
    public function canBeImpersonated(): bool
    {
        return ! $this->isSuperAdmin() && $this->status === StatusEnum::Enabled->value;
    }

    /**
     * Qualify a route suffix with this user's panel name, e.g. `roles.index`
     * becomes `admin.roles.index` or `staff.roles.index`.
     */
    public function panelRouteName(string $suffix): string
    {
        return $this->panel()?->route($suffix) ?? $suffix;
    }

    /**
     * The permission ids this user may grant to a sub-role. Two rules combine:
     * de-escalation (only permissions they hold; the super-admin may grant any)
     * AND delegatability (management/system permissions are never delegatable).
     *
     * @return Collection<int, int>
     */
    public function assignablePermissionIds(): Collection
    {
        // Memoised for the lifetime of the instance: a single roles request asks
        // for this three times (the controller's actor permissions and
        // assignable list, then the form request on save), and for a super-admin
        // each call reloads the whole permissions table.
        if ($this->assignablePermissionIds instanceof Collection) {
            return $this->assignablePermissionIds;
        }

        $base = $this->isSuperAdmin()
            ? Permission::query()->get(['id', 'name'])
            : $this->getAllPermissions();

        $delegatable = PermissionEnum::delegatable();

        return $this->assignablePermissionIds = $base
            ->filter(static fn ($permission): bool => in_array($permission->name, $delegatable, true))
            ->pluck('id')
            ->values();
    }

    /**
     * The panels this user may create/manage roles and users within. The
     * super-admin spans every panel; everyone else is locked to their own.
     *
     * @return list<Panel>
     */
    public function targetablePanels(): array
    {
        if ($this->isSuperAdmin()) {
            return Panels::all();
        }

        return array_values(array_filter([$this->panel()]));
    }

    /**
     * Cut a departing user's devices loose from their FCM topics.
     *
     * A soft delete is an UPDATE, so the `user_devices` cascade never fires and
     * the rows stay behind. `DeviceAudience` already skips them, which covers
     * token sends — but a TOPIC send is fanned out by Firebase against
     * subscriptions we hold no local veto over, so the deleted account kept
     * receiving every topic campaign until the tier-1 purge caught up, up to 90
     * days later.
     *
     * `deleting`, not `deleted`, because a force delete takes the rows with it
     * and we need the tokens while they still exist. Inline, matching
     * {@see \App\Console\Commands\PruneStaleDevices} — and a no-op when push
     * is disabled, since every FcmService topic call early-returns.
     */
    protected static function booted(): void
    {
        // A model `updated` event covers the admin screens and any action that
        // saves through Eloquent. `UserEraser` saves quietly and calls
        // `revokeApiTokens()` itself; a raw query-builder update fires nothing,
        // which is why `EnsureStaffIsActive` re-checks on every request.
        self::updated(function (self $user): void {
            $disabled = $user->wasChanged('status') && $user->status === StatusEnum::Disabled->value;
            $erased = $user->wasChanged('erased_at') && $user->erased_at !== null;

            if ($disabled || $erased) {
                $user->revokeApiTokens();
            }
        });

        self::deleting(function (self $user): void {
            $topics = app(TopicSubscriber::class);

            foreach ($user->devices()->cursor() as $device) {
                $topics->releaseDevice($device);
            }
        });
    }

    /**
     * The users the given actor may see in a list: never built-in role holders
     * (managed through their own modules), and for anyone but a super-admin only
     * users with a role in the actor's own panel.
     *
     * @param  Builder<self>  $query
     */
    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function visibleTo(Builder $query, self $actor): void
    {
        $query
            ->whereDoesntHave('roles', fn (Builder $roleQuery) => $roleQuery->whereIn('name', Roles::values()))
            ->unless($actor->isSuperAdmin(), fn (Builder $scoped) => $scoped->whereHas(
                'roles',
                fn (Builder $roleQuery) => $roleQuery->where('panel', $actor->panel()?->value),
            ));
    }

    /**
     * Users who have not opted out of this (channel, category) pair.
     *
     * Enforced here, in audience resolution, rather than in a notification's
     * `via()` — otherwise the compose page's preview would promise recipients
     * the send then silently drops, with no explanation for the gap.
     *
     * A missing preference row means subscribed, so this excludes rather than
     * includes. Security is never opt-outable, so it short-circuits.
     *
     * @param  Builder<self>  $query
     */
    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function acceptsNotification(
        Builder $query,
        CampaignChannelEnum $channel,
        NotificationCategoryEnum $category,
    ): void {
        if (! $category->isOptOutable()) {
            return;
        }

        $query->whereDoesntHave(
            'notificationPreferences',
            fn (Builder $preference) => $preference
                ->where('channel', $channel->value)
                ->where('category', $category->value)
                ->whereNotNull('opted_out_at'),
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'erased_at' => 'datetime',
            'password' => 'hashed',
            'status' => 'integer',
        ];
    }

    /**
     * Whether this user already holds everything the target can do.
     *
     * Rank and permissions are chosen independently when a role is created, so
     * outranking someone does not imply superseding them. Without this, a
     * high-level role holding only `impersonate.users` could assume a low-level
     * identity and acquire permissions its own holder was never granted —
     * impersonation as privilege escalation rather than as a support tool.
     *
     * Two kinds of authority are NOT permissions and so need checking separately:
     * `can_delegate` (which gates every method of UserPolicy and RolePolicy) and
     * main-user status (which gates the whole management surface behind the
     * `main` middleware). A strict permission subset does not imply either.
     */
    private function holdsEveryAuthorityOf(self $target): bool
    {
        if ($target->canDelegate() && ! $this->canDelegate()) {
            return false;
        }

        if ($target->isMainUser() && ! $this->isMainUser()) {
            return false;
        }

        return $this->holdsEveryPermissionOf($target);
    }

    private function holdsEveryPermissionOf(self $target): bool
    {
        $targetPermissions = $target->getAllPermissions()->pluck('name');

        if ($targetPermissions->isEmpty()) {
            return true;
        }

        $ownPermissions = $this->getAllPermissions()->pluck('name');

        return $targetPermissions->diff($ownPermissions)->isEmpty();
    }
}
