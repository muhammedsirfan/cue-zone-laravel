<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Models\Vendor;
use Illuminate\Support\Facades\DB;

final class UsageSummary
{
    public static function periodStart(Vendor $vendor): \Carbon\CarbonImmutable
    {
        $now = now($vendor->timezone)->toImmutable();
        $renewal = $vendor->subscription?->renews_on;
        $anchor = $renewal ? $now->setDate($now->year, $now->month, min($renewal->day, $now->daysInMonth))->startOfDay() : $now->startOfMonth();
        if ($anchor->isFuture()) {
            $previous = $anchor->subMonthNoOverflow();
            $anchor = $previous->day(min($renewal->day, $previous->daysInMonth));
        }

        return $anchor;
    }

    public static function forVendor(Vendor $vendor): array
    {
        $start = self::periodStart($vendor);
        $calls = DB::table('call_sessions')->where('vendor_id', $vendor->id)
            ->where('created_at', '>=', $start->utc())->whereNotNull('ended_at');

        return [
            'includedMinutes' => $vendor->subscription?->plan?->included_minutes ?? 0,
            'includedChats' => $vendor->subscription?->plan?->included_chats ?? 0,
            'since' => $start->toDateString(),
            'calls' => $calls->count(),
            'minutes' => (int) $calls->selectRaw('COALESCE(SUM(CEIL(duration_seconds / 60.0)), 0) AS minutes')->value('minutes'),
            'balance' => VoiceWallet::balance($vendor->id),
            'chats' => DB::table('assistant_chats')->where('vendor_id', $vendor->id)->where('created_at', '>=', $start->utc())->count(),
        ];
    }
}
