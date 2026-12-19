<?php

declare(strict_types=1);

namespace App\Support\Identity;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;
use LogicException;

/**
 * How long an API token lives.
 *
 * A token of a model in `security.tokens.idle_models` (customers by default) lasts
 * until it is revoked, or goes `idle_days` without use (`last_used_at`, else
 * `created_at`), or passes the optional `max_days` cap. Every other token, staff
 * included, dies `staff_minutes` after creation however recently it was used.
 * `idle_days = 0` turns the idle rule off, which leaves `sanctum.expiration` and
 * `max_days` as the only lifetime an idle model has. A token without `created_at`
 * is refused.
 */
final class TokenLifetime
{
    /** The Sanctum callback: `$isValid` already covers `expires_at`, `sanctum.expiration` and the provider. */
    public static function isValid(PersonalAccessToken $token, bool $isValid): bool
    {
        if (! $isValid || $token->created_at === null) {
            return false;
        }

        if (! in_array($token->tokenable_type, self::idleTypes(), true)) {
            return $token->created_at->greaterThan(now()->subMinutes(self::staffMinutes()));
        }

        if (self::idleDays() > 0 && ! self::lastActivity($token)->greaterThan(now()->subDays(self::idleDays()))) {
            return false;
        }

        return self::maxDays() === null || $token->created_at->greaterThan(now()->subDays(self::maxDays()));
    }

    /** Deletes every token past its lifetime and returns how many. */
    public static function prune(): int
    {
        $deleted = 0;

        if (self::idleDays() > 0) {
            $cutoff = now()->subDays(self::idleDays());

            $deleted += PersonalAccessToken::query()
                ->whereIn('tokenable_type', self::idleTypes())
                ->where(fn (Builder $query): Builder => $query
                    ->where('last_used_at', '<=', $cutoff)
                    ->orWhere(fn (Builder $query): Builder => $query->whereNull('last_used_at')->where('created_at', '<=', $cutoff)))
                ->delete();
        }

        if (self::maxDays() !== null) {
            $deleted += PersonalAccessToken::query()
                ->whereIn('tokenable_type', self::idleTypes())
                ->where('created_at', '<=', now()->subDays(self::maxDays()))
                ->delete();
        }

        // A day of slack as `sanctum:prune-expired --hours=24` gave these tokens.
        $deleted += PersonalAccessToken::query()
            ->whereNotIn('tokenable_type', self::idleTypes())
            ->where('created_at', '<=', now()->subMinutes(self::staffMinutes())->subDay())
            ->delete();

        $deleted += PersonalAccessToken::query()
            ->where('expires_at', '<=', now()->subDay())
            ->delete();

        if (config('sanctum.expiration') !== null) {
            $deleted += PersonalAccessToken::query()
                ->where('created_at', '<=', now()->subMinutes((int) config('sanctum.expiration'))->subDay())
                ->delete();
        }

        return $deleted;
    }

    private static function lastActivity(PersonalAccessToken $token): CarbonInterface
    {
        return $token->last_used_at ?? $token->created_at;
    }

    /** @return list<string> */
    private static function idleTypes(): array
    {
        return array_values(array_map(
            fn (string $model): string => class_exists($model)
                ? (new $model)->getMorphClass()
                : throw new LogicException("security.tokens.idle_models lists {$model}, which does not exist."),
            (array) config('security.tokens.idle_models', []),
        ));
    }

    private static function idleDays(): int
    {
        return (int) config('security.tokens.idle_days', 90);
    }

    private static function maxDays(): ?int
    {
        return config('security.tokens.max_days') ?: null;
    }

    private static function staffMinutes(): int
    {
        return (int) config('security.tokens.staff_minutes', 43200);
    }
}
