<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Contracts\PurgesExternalState;
use App\Enums\DevicePlatformEnum;
use App\Support\Notifications\TopicSubscriber;
use App\Traits\HasPersonalData;
use App\Traits\HasPushToken;
use App\Traits\HasStatus;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * A push-capable client (browser profile or native app install), identified
 * across token refreshes by `device_id`.
 *
 * No SoftDeletes: a trashed row would keep its `token_hash` occupying the unique
 * index, so re-registering the same browser would collide with an invisible row.
 * Not Auditable: registrations and heartbeats churn far too often.
 *
 * Token hashing, `pushable()` and `markFailed()` live in {@see HasPushToken},
 * shared with {@see CustomerDevice}.
 *
 * @mixin IdeHelperUserDevice
 */
#[Fillable([
    'user_id',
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
final class UserDevice extends Model implements ErasesPersonalData, ExportsPersonalData, PurgesExternalState
{
    /** @use HasFactory<\Database\Factories\UserDeviceFactory> */
    use HasFactory, HasPersonalData, HasPushToken, HasStatus, HasUuid;

    /**
     * Unsubscribe at FCM before the rows go.
     *
     * Dropping the row alone leaves the token subscribed to its topics at
     * Firebase forever — we would simply have lost our record of it, which is the
     * trap {@see \App\Console\Commands\PruneStaleDevices} also avoids.
     *
     * External state rather than part of the erasure itself, precisely so it runs
     * outside the transaction: it is an HTTP round trip per topic, and holding a
     * database transaction open across those makes a slow third party a database
     * problem — while a network blip would roll the whole erasure back.
     */
    public static function purgeExternalState(PersonalDataSubject $subject): int
    {
        $topics = app(TopicSubscriber::class);
        $unsubscribed = 0;

        foreach (self::query()->where('user_id', $subject->getKey())->cursor() as $device) {
            $topics->releaseDevice($device);
            $unsubscribed++;
        }

        return $unsubscribed;
    }

    /**
     * Register or refresh an installation's token. Keyed on (user_id, device_id),
     * so a rotated token updates the existing row. Any other row already holding
     * the token is removed first, since it addresses one installation only.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function register(User $user, array $attributes): self
    {
        $hash = self::hashToken((string) $attributes['token']);

        // The same phone may have been a customer device; see CustomerDevice::register().
        CustomerDevice::query()->where('token_hash', $hash)->each(function (CustomerDevice $stale): void {
            app(TopicSubscriber::class)->releaseDevice($stale);
            $stale->delete();
        });

        $device = DB::transaction(function () use ($user, $attributes, $hash): self {

            self::query()
                ->where('token_hash', $hash)
                ->where(fn (Builder $query) => $query
                    ->where('user_id', '!=', $user->id)
                    ->orWhere('device_id', '!=', $attributes['device_id']))
                ->delete();

            return self::query()->updateOrCreate(
                ['user_id' => $user->id, 'device_id' => $attributes['device_id']],
                [
                    ...$attributes,
                    'last_used_at' => now(),
                    // The client re-posting a token is what pruning treats as fresh.
                    'token_refreshed_at' => now(),
                    'failed_at' => null,
                    'failure_reason' => null,
                    // `topics` is deliberately absent: it is owned by
                    // TopicSubscriber, and the existing value has to survive
                    // this upsert so the sync can diff against it rather than
                    // re-subscribing everything on every registration.
                ],
            );
        });

        self::evictBeyondCap(self::query()->where('user_id', $user->id), $device);

        return $device;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The registration token is a credential; the fingerprint around it is the personal data. */
    protected static function personalDataExcept(): array
    {
        return ['token', 'token_hash'];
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
