<?php

declare(strict_types=1);

namespace App\Traits;

use App\Enums\StatusEnum;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * What every row holding an FCM registration token has in common, so staff and
 * customer devices are hashed, filtered and retired by one piece of code.
 *
 * The table needs `token`, `token_hash`, `status`, `push_enabled`, `failed_at`,
 * `failure_reason` and `platform`.
 *
 * @phpstan-require-extends Model
 */
trait HasPushToken
{
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Flag dead tokens rather than deleting them, so the owner can see why a
     * device stopped receiving pushes.
     *
     * @param  array<int, string>  $tokens
     */
    public static function markFailed(array $tokens, string $reason): int
    {
        if ($tokens === []) {
            return 0;
        }

        return static::query()
            ->whereIn('token_hash', array_map(static::hashToken(...), $tokens))
            ->update(['failed_at' => now(), 'failure_reason' => $reason]);
    }

    /**
     * Keep an owner at `push.max_devices_per_owner` by dropping the devices used
     * least recently, never `$keep`. Unsubscribes each one first, so no phone is
     * left on a topic.
     *
     * @param  Builder<static>  $owned  The owner's devices.
     */
    protected static function evictBeyondCap(Builder $owned, self $keep): void
    {
        $excess = $owned->clone()->count() - max(1, (int) config('push.max_devices_per_owner', 20));

        if ($excess <= 0) {
            return;
        }

        $owned->clone()
            ->whereKeyNot($keep->getKey())
            ->oldest('last_used_at')
            ->orderBy('id')
            ->limit($excess)
            ->get()
            ->each(function (self $device): void {
                app(TopicSubscriber::class)->releaseDevice($device);
                $device->delete();
            });
    }

    /**
     * The hash carries the unique index, since MySQL cannot index the text column.
     *
     * @return Attribute<mixed, mixed>
     */
    protected function token(): Attribute
    {
        return Attribute::make(set: fn (?string $value): array => [
            'token' => $value,
            'token_hash' => $value === null ? null : static::hashToken($value),
        ]);
    }

    /**
     * Active, not muted by their owner, and not known-dead.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function pushable(Builder $query): void
    {
        $query->where('status', StatusEnum::Enabled->value)
            ->where('push_enabled', true)
            ->whereNull('failed_at');
    }

    /**
     * @param  Builder<static>  $query
     * @param  array<int, string>|string  $platform
     */
    #[Scope]
    protected function platform(Builder $query, array|string $platform): void
    {
        $query->whereIn('platform', (array) $platform);
    }
}
