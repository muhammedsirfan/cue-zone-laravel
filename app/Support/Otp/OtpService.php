<?php

declare(strict_types=1);

namespace App\Support\Otp;

use App\Contracts\OtpPurpose;
use App\Enums\FoundationApiError;
use App\Enums\OtpChannelEnum;
use App\Jobs\SendOneTimeCodeEmail;
use App\Jobs\SendOneTimeCodeSms;
use App\Models\OneTimeCode;
use App\Support\Api\ApiException;
use App\Support\DisplayTime;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * One-time codes by email or SMS, for any {@see OtpPurpose}.
 *
 * - A code is stored only as an HMAC, and a mail or SMS job carries a cache key
 *   instead of the code, so no table, queue payload, log line or subject holds it.
 * - A code verifies once, for its purpose, channel and destination. A new send
 *   retires the previous code of the same source only: someone else asking for a
 *   code must not cancel the owner's pending one.
 * - Guesses are budgeted per code and per destination and purpose per display
 *   day across codes, so asking for a new code never resets the budget.
 * - Sends are capped per destination and purpose, per source and, for SMS,
 *   app-wide; the locks make parallel requests count against each other. A
 *   purpose of its own keeps one flow's sends from using up another's caps.
 *
 * A caller that must not reveal whether a destination has an account sends with
 * `$deliver = false` for an unknown one: everything, caps, rows, cache write and
 * queued job (a no-op one) happens as for a real one except the message itself,
 * by email or SMS.
 */
final readonly class OtpService
{
    /**
     * @throws InvalidArgumentException when the destination cannot receive a code
     * @throws ApiException when a cooldown, a send cap or the SMS allowlist applies
     */
    public function send(OtpPurpose $purpose, OtpChannelEnum $channel, string $destination, bool $deliver = true): OtpSent
    {
        $destination = $channel->normalise($destination);

        if (! $channel->accepts($destination)) {
            throw new InvalidArgumentException('Malformed one-time code destination.');
        }

        $this->assertCountryAllowed($channel, $destination);

        $limits = (array) config('security.otp.limits');
        $identifierHash = OneTimeCode::hash($destination);
        $source = OtpSendWindow::source(request()->ip());

        // Non-blocking: a parallel send to the same destination, or from the same
        // source, counts as a send inside the cooldown. The app-wide lock is shared
        // by every SMS, so it waits a moment instead.
        $locks = array_filter([
            Cache::lock('otp:send:'.$purpose->value.':'.$identifierHash, 10),
            $source === null ? null : Cache::lock('otp:send:source:'.OneTimeCode::hash($source), 10),
        ]);
        $appLock = $channel === OtpChannelEnum::Sms ? Cache::lock('otp:send:sms', 10) : null;

        foreach ($locks as $lock) {
            if (! $lock->get()) {
                $this->release($locks);

                throw ApiException::of(FoundationApiError::OtpResendTooSoon, ['retry_after' => (int) $limits['cooldown_seconds']]);
            }
        }

        if ($appLock instanceof Lock) {
            try {
                $appLock->block(3);
                $locks[] = $appLock;
            } catch (LockTimeoutException) {
                $this->release($locks);

                throw ApiException::of(FoundationApiError::OtpResendTooSoon, ['retry_after' => (int) $limits['cooldown_seconds']]);
            }
        }

        try {
            $now = CarbonImmutable::now();
            $fixedCode = FixedCode::for($channel, $destination);
            $code = $fixedCode ?? mb_str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
            $expiresAt = $now->addMinutes((int) $limits['ttl_minutes']);

            OtpSendWindow::assertAllowed(
                $this->recentSends($purpose, OneTimeCode::hashes($destination), $now),
                $source === null ? 0 : OneTimeCode::query()->where('ip', $source)->where('created_at', '>', $this->bound($now->subHour()))->count(),
                $now->getTimestamp(),
                $source,
                DisplayTime::startOfDay($now)->getTimestamp(),
                DisplayTime::startOfDay($now)->addDay()->startOfDay()->getTimestamp(),
            );

            if ($channel === OtpChannelEnum::Sms) {
                $this->assertAppSmsCeilings($now, $limits);
            }

            DB::transaction(function () use ($purpose, $channel, $identifierHash, $code, $expiresAt, $now, $source, $destination): void {
                OneTimeCode::query()
                    ->where('purpose', $purpose->value)
                    ->where('channel', $channel->value)
                    ->whereIn('identifier_hash', OneTimeCode::hashes($destination))
                    ->when($source === null, static fn ($query) => $query->whereNull('ip'), static fn ($query) => $query->where('ip', $source))
                    ->whereNull('consumed_at')
                    ->whereNull('invalidated_at')
                    ->update(['invalidated_at' => $now]);

                OneTimeCode::query()->create([
                    'purpose' => $purpose->value,
                    'channel' => $channel,
                    'identifier_hash' => $identifierHash,
                    'code_hash' => OneTimeCode::hash($code),
                    'expires_at' => $expiresAt,
                    'ip' => $source,
                ]);
            });
        } finally {
            $this->release($locks);
        }

        $this->deliver($channel, $destination, $code, $fixedCode !== null, $deliver, (int) $limits['ttl_minutes']);

        return new OtpSent(
            $channel->mask($destination),
            $expiresAt,
            $now->addSeconds((int) $limits['cooldown_seconds']),
            (int) $limits['max_attempts'],
        );
    }

    /**
     * Any pending, unexpired, unlocked code of the destination and purpose may
     * match, each compared in constant time. A wrong guess counts once, on the
     * newest such code, and against the destination's budget for the day; with
     * that budget spent the right code is refused too.
     */
    public function verify(OtpPurpose $purpose, OtpChannelEnum $channel, string $destination, string $code): OtpVerification
    {
        $hashes = OneTimeCode::identifierHashes($channel, $destination);
        $candidates = OneTimeCode::hashes(mb_trim($code));
        $limits = (array) config('security.otp.limits');

        return DB::transaction(function () use ($purpose, $channel, $hashes, $candidates, $limits): OtpVerification {
            $now = CarbonImmutable::now();
            $dayStart = $this->bound(DisplayTime::startOfDay($now));

            // Locks every code of the day, so parallel guesses at one destination
            // take turns and cannot overshoot the budget.
            /** @var Collection<int, OneTimeCode> $rows */
            $rows = OneTimeCode::query()
                ->where('purpose', $purpose->value)
                ->where('channel', $channel->value)
                ->whereIn('identifier_hash', $hashes)
                ->where(static fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query
                    ->where('created_at', '>=', $dayStart)
                    ->orWhere(static fn (\Illuminate\Contracts\Database\Query\Builder $pending) => $pending->whereNull('consumed_at')->whereNull('invalidated_at')))
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            $pending = $rows->filter(static fn (OneTimeCode $row): bool => $row->consumed_at === null && $row->invalidated_at === null);
            $live = $pending->filter(static fn (OneTimeCode $row): bool => $row->expires_at->isFuture());
            $open = $live->filter(static fn (OneTimeCode $row): bool => $row->attempts < (int) $limits['max_attempts']);

            // Every open code is compared, and a decoy when there is none, so a
            // missing challenge costs the same as a wrong code.
            $compared = $open->map(fn (OneTimeCode $row): array => [$row, $this->matches($row->code_hash, $candidates)]);
            $decoy = $open->isEmpty() && $this->matches(str_repeat('0', 64), $candidates);
            $match = $decoy ? null : $compared->first(static fn (array $pair): bool => $pair[1])[0] ?? null;

            $wrongToday = (int) $rows->filter(static fn (OneTimeCode $row): bool => $row->created_at >= $dayStart)->sum('attempts');
            $ceiling = (int) $limits['max_wrong_per_day'];

            if ($ceiling >= 1 && $wrongToday >= $ceiling) {
                return new OtpVerification(FoundationApiError::OtpLocked);
            }

            if ($match instanceof OneTimeCode) {
                $match->forceFill(['consumed_at' => $now])->save();
                $pending->reject(static fn (OneTimeCode $row): bool => $row->is($match))
                    ->each(static fn (OneTimeCode $row) => $row->forceFill(['invalidated_at' => $now])->save());

                return new OtpVerification;
            }

            if ($pending->isEmpty()) {
                return new OtpVerification(FoundationApiError::OtpInvalid);
            }

            if ($live->isEmpty()) {
                return new OtpVerification(FoundationApiError::OtpExpired);
            }

            if ($open->isEmpty()) {
                return new OtpVerification(FoundationApiError::OtpLocked);
            }

            $open->firstOrFail()->increment('attempts');

            return new OtpVerification(FoundationApiError::OtpInvalid);
        });
    }

    /**
     * Forgets every code sent to the destination, which lifts its cooldown and
     * caps and voids any pending code. Returns the rows removed.
     */
    public function unlock(OtpChannelEnum $channel, string $destination): int
    {
        return OneTimeCode::query()->whereIn('identifier_hash', OneTimeCode::identifierHashes($channel, $destination))->delete();
    }

    /**
     * @param  list<string>  $identifierHashes
     * @return list<array{at: int, source: ?string}>
     */
    private function recentSends(OtpPurpose $purpose, array $identifierHashes, CarbonImmutable $now): array
    {
        $since = min($now->subHour(), DisplayTime::startOfDay($now));

        return OneTimeCode::query()
            ->where('purpose', $purpose->value)
            ->whereIn('identifier_hash', $identifierHashes)
            ->where('created_at', '>=', $this->bound($since))
            ->get(['id', 'created_at', 'ip'])
            ->map(static fn (OneTimeCode $code): array => ['at' => $code->created_at->getTimestamp(), 'source' => $code->ip])
            ->values()
            ->all();
    }

    /**
     * The SMS the whole app sends, which bounds what a pumping attack can cost
     * however many numbers and sources it spreads over.
     *
     * @param  array<string, mixed>  $limits
     */
    private function assertAppSmsCeilings(CarbonImmutable $now, array $limits): void
    {
        $windows = [
            'hour' => [(int) $limits['sms_per_hour'], $now->subHour(), 3600],
            'day' => [(int) $limits['sms_per_day'], DisplayTime::startOfDay($now), max(1, DisplayTime::startOfDay($now)->addDay()->startOfDay()->getTimestamp() - $now->getTimestamp())],
        ];

        foreach ($windows as $window => [$ceiling, $since, $retryAfter]) {
            if ($ceiling < 1) {
                continue;
            }

            $sent = OneTimeCode::query()->where('channel', OtpChannelEnum::Sms->value)->where('created_at', '>=', $this->bound($since))->count();

            if ($sent >= $ceiling) {
                Log::warning('The app-wide one-time code SMS ceiling was reached.', ['window' => $window, 'ceiling' => $ceiling]);

                throw ApiException::of(FoundationApiError::OtpSendLimit, ['retry_after' => $retryAfter]);
            }
        }
    }

    private function assertCountryAllowed(OtpChannelEnum $channel, string $destination): void
    {
        $listed = config('security.otp.sms_country_prefixes');
        $prefixes = array_filter(array_map(OtpChannelEnum::Sms->normalise(...), explode(',', is_string($listed) ? $listed : '')), static fn (string $prefix): bool => $prefix !== '');

        if ($channel === OtpChannelEnum::Sms && $prefixes !== [] && ! array_any($prefixes, static fn (string $prefix): bool => str_starts_with($destination, $prefix))) {
            throw ApiException::of(FoundationApiError::OtpDestinationNotAllowed);
        }
    }

    /** @param  list<string>  $candidates */
    private function matches(string $stored, array $candidates): bool
    {
        $matched = false;

        foreach ($candidates as $candidate) {
            $matched = hash_equals($stored, $candidate) || $matched;
        }

        return $matched;
    }

    /** Bound in the application time zone: a Carbon binds as the wall clock of its own zone. */
    private function bound(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone((string) config('app.timezone'));
    }

    /** @param  array<int, Lock>  $locks */
    private function release(array $locks): void
    {
        foreach ($locks as $lock) {
            $lock->release();
        }
    }

    private function deliver(OtpChannelEnum $channel, string $destination, string $code, bool $fixed, bool $deliver, int $minutes): void
    {
        if ($channel === OtpChannelEnum::Email) {
            dispatch(new SendOneTimeCodeEmail($destination, CodeStash::put($code), $minutes, app()->getLocale(), $deliver));

            return;
        }

        if ($fixed) {
            Log::warning('A fixed one-time code was issued; the SMS transport was skipped.', ['destination' => $channel->mask($destination)]);

            return;
        }

        dispatch(new SendOneTimeCodeSms($destination, CodeStash::put($code), $minutes, app()->getLocale(), $deliver));
    }
}
