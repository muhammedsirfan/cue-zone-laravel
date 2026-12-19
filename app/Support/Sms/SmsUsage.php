<?php

declare(strict_types=1);

namespace App\Support\Sms;

use App\Support\DisplayTime;
use Illuminate\Support\Facades\DB;

/** Daily SMS counters, one row per (business day, source, status). */
final class SmsUsage
{
    public const string CAMPAIGN = 'campaign';

    public const string SENT = 'sent';

    public const string FAILED = 'failed';

    public const string SKIPPED = 'skipped';

    public static function record(string $source, string $status, int $segments): void
    {
        $now = now();

        // Incremented on the stored column in one statement, so parallel workers
        // never overwrite each other's count.
        DB::table('sms_usage_daily')->upsert(
            [[
                'date' => DisplayTime::now()->toDateString(),
                'source' => $source,
                'status' => $status,
                'messages' => 1,
                'segments' => $segments,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['date', 'source', 'status'],
            [
                'messages' => DB::raw('`sms_usage_daily`.`messages` + 1'),
                'segments' => DB::raw('`sms_usage_daily`.`segments` + '.$segments),
                'updated_at' => $now,
            ],
        );
    }

    /** Segments the provider accepted on a business day, across every source. */
    public static function segmentsSentOn(string $date): int
    {
        return (int) DB::table('sms_usage_daily')
            ->where('date', $date)
            ->where('status', self::SENT)
            ->sum('segments');
    }
}
