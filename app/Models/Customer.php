<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\PersonalDataSubject;
use App\Contracts\ResolvesCustomerSmsNumbers;
use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Enums\StatusEnum;
use App\Jobs\SyncCustomerTopicsJob;
use App\Notifications\CustomerResetPassword;
use App\Traits\HasStatus;
use App\Traits\HasUuid;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use SensitiveParameter;

/**
 * A mobile-app account. Deliberately not a {@see User}: staff and customers are
 * different populations, and sharing a table would let a customer token reach a
 * staff route by construction.
 *
 * Not Auditable: the only secret column is `password`, and security events are
 * written explicitly through {@see \App\Support\Audit\SecurityAudit}.
 *
 * @property CarbonImmutable|null $email_verified_at
 * @property CarbonImmutable|null $erased_at
 *
 * @mixin IdeHelperCustomer
 */
#[Fillable([
    'name',
    'email',
    'password',
    'status',
    'locale',
])]
#[Hidden([
    'id',
    'password',
    'remember_token',
])]
final class Customer extends Authenticatable implements HasLocalePreference, PersonalDataSubject
{
    /** @use HasFactory<CustomerFactory> */
    use HasApiTokens, HasFactory, HasStatus, HasUuid, Notifiable, SoftDeletes;

    /**
     * Whether this account may use the API right now. Checked on every request,
     * not only at login, because disabling an account has to take effect on
     * tokens that were already issued.
     */
    public function isActive(): bool
    {
        return $this->status === StatusEnum::Enabled->value && $this->erased_at === null;
    }

    /**
     * The language mail and notifications to this customer are written in. Falls
     * back to the app default, not the active locale, like {@see User::preferredLocale()}.
     */
    public function preferredLocale(): string
    {
        return in_array($this->locale, config('app.locales'), true) ? $this->locale : (string) config('app.default_locale');
    }

    /**
     * Send the customer version of the reset email: same message, but the link
     * opens the customer page, not the staff one.
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new CustomerResetPassword($token));
    }

    /**
     * @return HasMany<CustomerDevice, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(CustomerDevice::class);
    }

    /**
     * @return HasMany<CustomerNotificationPreference, $this>
     */
    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(CustomerNotificationPreference::class);
    }

    /**
     * Whether this customer consents to a (channel, category) pair right now:
     * their stored choice, else the configured default. Security is always on.
     */
    public function acceptsNotificationOn(CampaignChannelEnum $channel, NotificationCategoryEnum $category): bool
    {
        return self::query()
            ->whereKey($this->getKey())
            ->acceptsNotification($channel, $category)
            ->exists();
    }

    /**
     * Tokens for the FCM channel, so `$customer->notify(new PushNotification(...))`
     * reaches every device they have not muted.
     *
     * A disabled or erased account receives nothing even though its device rows
     * still exist until the erasure runs.
     *
     * @return array<int, string>
     */
    public function routeNotificationForFcm(): array
    {
        return $this->isActive() ? $this->devices()->pushable()->pluck('token')->all() : [];
    }

    /**
     * The number SMS goes to, in E.164 form. The project decides where it lives
     * ({@see ResolvesCustomerSmsNumbers}); the default has none.
     */
    public function routeNotificationForSms(): ?string
    {
        return $this->isActive() ? app(ResolvesCustomerSmsNumbers::class)->numberFor($this) : null;
    }

    protected static function booted(): void
    {
        // A disabled account leaves its topics, and a re-enabled one rejoins the ones it consented to.
        self::updated(static function (self $customer): void {
            if ($customer->wasChanged('status')) {
                SyncCustomerTopicsJob::dispatch($customer->getKey())->afterCommit();
            }
        });
    }

    /**
     * Customers who consent to a (channel, category) pair. A pair the category
     * does not support (Service by email) matches nobody.
     *
     * @param  Builder<self>  $query
     */
    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function acceptsNotification(
        Builder $query,
        CampaignChannelEnum $channel,
        NotificationCategoryEnum $category,
    ): void {
        if (! $category->supportsChannel($channel)) {
            $query->whereRaw('1 = 0');

            return;
        }

        if (! $category->isOptOutable()) {
            return;
        }

        $matching = fn (Builder $preference, bool $enabled) => $preference
            ->where('channel', $channel->value)
            ->where('category', $category->value)
            ->where('enabled', $enabled);

        if ($category->customerDefault()) {
            $query->whereDoesntHave('notificationPreferences', fn (Builder $preference) => $matching($preference, false));

            return;
        }

        $query->whereHas('notificationPreferences', fn (Builder $preference) => $matching($preference, true));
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
}
