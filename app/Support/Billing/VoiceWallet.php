<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Models\CallSession;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class VoiceWallet
{
    public static function balance(int $vendorId): int
    {
        return (int) DB::table('voice_ledger')->where('vendor_id', $vendorId)->sum('credits');
    }

    public static function topUp(Vendor $vendor, int $minutes, string $reference, int $actor): void
    {
        DB::transaction(function () use ($vendor, $minutes, $reference, $actor): void {
            Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
            if (DB::table('voice_ledger')->where('reference', $reference)->exists()) {
                return;
            }
            DB::table('voice_ledger')->insert([
                'vendor_id' => $vendor->id, 'reference' => $reference, 'credits' => $minutes,
                'kind' => 'top_up', 'created_by' => $actor, 'created_at' => now(),
            ]);
        });
    }

    private static function allowance(Vendor $vendor): int
    {
        $included = (int) $vendor->subscription?->plan?->included_minutes;
        if (! $included) {
            return 0;
        }
        $used = DB::table('call_sessions')->where('vendor_id', $vendor->id)
            ->where('created_at', '>=', UsageSummary::periodStart($vendor)->utc())
            ->selectRaw('COALESCE(SUM(COALESCE(CEIL(duration_seconds / 60.0), reserved_minutes)), 0) AS used')->value('used');

        return max(0, $included - (int) $used);
    }

    public static function available(Vendor $vendor): bool
    {
        $rate = $vendor->subscription?->plan?->minute_cost ?? 1;

        return self::allowance($vendor) > 0 || self::balance($vendor->id) >= $rate;
    }

    public static function reserve(int $vendorId, CallSession $call): int
    {
        $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendorId);
        $included = min(10, self::allowance($vendor));
        $rate = (int) ($vendor->subscription?->plan?->minute_cost ?? 1);
        $minutes = $rate ? min(10, $included + intdiv(self::balance($vendorId), $rate)) : 10;
        abort_if($minutes < 1, 402, 'Voice allowance exhausted.');
        $call->included_reservation = $included;
        $call->minute_cost = $rate;
        DB::table('voice_ledger')->insert([
            'vendor_id' => $vendorId, 'reference' => Str::uuid()->toString(),
            'kind' => 'reservation', 'credits' => -($minutes - $included) * $rate, 'created_at' => now(),
        ]);

        return $minutes;
    }

    public static function beginChat(int $vendorId, string $session): void
    {
        DB::transaction(function () use ($vendorId, $session): void {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendorId);
            $period = UsageSummary::periodStart($vendor)->utc();
            $chats = DB::table('assistant_chats')->where('vendor_id', $vendorId);
            if ((clone $chats)->where('session', $session)->exists()) {
                return;
            }
            $plan = $vendor->subscription->plan;
            $charge = $chats->where('created_at', '>=', $period)->count() < $plan->included_chats ? 0 : (int) $plan->chat_cost;
            abort_if(self::balance($vendorId) < $charge, 402);
            DB::table('assistant_chats')->insert(['vendor_id' => $vendorId, 'session' => $session, 'created_at' => now()]);
            DB::table('voice_ledger')->insert([
                'vendor_id' => $vendorId, 'reference' => $session, 'kind' => 'chat',
                'credits' => -$charge, 'created_at' => now(),
            ]);
        });
    }

    /** A locked call can be settled once, even when a provider retries its end event. */
    public static function finish(CallSession $call, array $data, bool $failedBeforeConnect = false): void
    {
        if ($call->ended_at) {
            return;
        }
        Vendor::query()->lockForUpdate()->findOrFail($call->vendor_id);
        $seconds = $failedBeforeConnect ? 0 : min($call->reserved_minutes * 60, max(1, (int) $call->created_at->diffInSeconds(now())));
        $unused = $call->reserved_minutes - max($call->included_reservation, (int) ceil($seconds / 60));
        DB::table('voice_ledger')->insert([
            'vendor_id' => $call->vendor_id, 'reference' => $call->uuid,
            'kind' => 'settlement', 'credits' => $unused * $call->minute_cost, 'created_at' => now(),
        ]);
        $call->duration_seconds = $seconds;
        $call->provider_seconds = $data['durationSeconds'] ?? null;
        $call->outcome = $data['outcome'];
        $call->summary = $data['summary'] ?? null;
        $call->ended_at = $call->created_at->copy()->addSeconds($seconds);
        $call->save();
    }

    public static function expire(): void
    {
        app(\App\Support\Tenancy\VendorContext::class)->asPlatform(function (): void {
            CallSession::query()->whereNull('ended_at')->where('created_at', '<=', now()->subMinute())
                ->chunkById(100, function ($calls): void {
                    foreach ($calls as $call) {
                        if ($call->created_at->copy()->addMinutes($call->reserved_minutes)->isPast()) {
                            DB::transaction(function () use ($call): void {
                                $locked = CallSession::query()->lockForUpdate()->find($call->id);
                                if ($locked) {
                                    self::finish($locked, ['outcome' => 'failed']);
                                }
                            });
                        }
                    }
                });
        });
    }
}
