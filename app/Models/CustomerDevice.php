<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DevicePlatformEnum;
use App\Support\Notifications\TopicSubscriber;
use App\Traits\HasPushToken;
use App\Traits\HasStatus;
use App\Traits\HasUuid;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * A push-capable install of the mobile app, identified across token refreshes by
 * `device_id`. The customer twin of {@see UserDevice}: same columns, same token
 * handling ({@see HasPushToken}), different owner.
 *
 * Not personal-data registered: {@see \App\Support\Privacy\CustomerEraser}
 * removes these rows itself, after unsubscribing them at FCM.
 *
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $token_refreshed_at
 * @property CarbonImmutable|null $failed_at
 *
 * @mixin IdeHelperCustomerDevice
 */
#[Fillable([
    'customer_id',
    'device_id',
    'token',
    'platform',
    'app_version',
    'device_name',
    'device_model',
    'os_version',
    'browser',
    'locale',
    'timezone',
    'ip_address',
    'topics',
    'push_enabled',
    'last_used_at',
    'token_refreshed_at',
    'failed_at',
    'failure_reason',
])]
#[Hidden(['token', 'token_hash'])]
final class CustomerDevice extends Model
{
    /** @use HasFactory<CustomerDeviceFactory> */
    use HasFactory, HasPushToken, HasStatus, HasUuid;

    /**
     * Register or refresh an installation's token. Keyed on
     * (customer_id, device_id), so a rotated token updates the existing row. Any
     * other row already holding the token is removed first, since a token
     * addresses one installation only: a phone handed to someone else must stop
     * pushing to the previous owner.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function register(Customer $customer, array $attributes): self
    {
        $hash = self::hashToken((string) $attributes['token']);

        // The same phone may have been a staff device. Unsubscribe first, while the
        // row still says which topics to leave; deleting it alone strands them at Firebase.
        UserDevice::query()->where('token_hash', $hash)->each(function (UserDevice $stale): void {
            app(TopicSubscriber::class)->releaseDevice($stale);
            $stale->delete();
        });

        $device = DB::transaction(function () use ($customer, $attributes, $hash): self {

            self::query()
                ->where('token_hash', $hash)
                ->where(fn (Builder $query) => $query
                    ->where('customer_id', '!=', $customer->id)
                    ->orWhere('device_id', '!=', $attributes['device_id']))
                ->delete();

            return self::query()->updateOrCreate(
                ['customer_id' => $customer->id, 'device_id' => $attributes['device_id']],
                // @phpstan-ignore argument.type (keys come from the validated register payload, whose names Larastan cannot see)
                [
                    ...$attributes,
                    'last_used_at' => now(),
                    'token_refreshed_at' => now(),
                    'failed_at' => null,
                    'failure_reason' => null,
                    // `topics` is deliberately absent: TopicSubscriber owns it,
                    // and the existing value has to survive this upsert.
                ],
            );
        });

        self::evictBeyondCap(self::query()->where('customer_id', $customer->id), $device);

        return $device;
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => DevicePlatformEnum::class,
            'topics' => 'array',
            'push_enabled' => 'boolean',
            'last_used_at' => 'datetime',
            'token_refreshed_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }
}
