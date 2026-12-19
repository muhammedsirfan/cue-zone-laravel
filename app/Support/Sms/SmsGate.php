<?php

declare(strict_types=1);

namespace App\Support\Sms;

use App\Contracts\SmsTransport;
use App\Support\DisplayTime;
use Illuminate\Support\Facades\Cache;

/**
 * Sends a campaign text through {@see SmsTransport} within the daily caps:
 * `sms.daily_cap_per_number` texts to one number and `sms.campaign_daily_cap`
 * segments for the whole day, both per business day in {@see DisplayTime}.
 *
 * Writes no per-message row: the counts live in `sms_usage_daily` and the
 * campaign's channel row, so no number or text is stored here.
 */
final readonly class SmsGate
{
    public const string INVALID_NUMBER = 'invalid_number';

    public const string PER_NUMBER_LIMIT = 'per_number_limit';

    public const string DAILY_CAP = 'daily_cap';

    public function __construct(private SmsTransport $transport) {}

    /**
     * @return array{status: 'sent'|'failed'|'skipped', error: ?string, segments: int}
     */
    public function sendCampaign(string $to, string $text): array
    {
        $segments = SmsSegments::count($text)['segments'];

        $refused = match (true) {
            preg_match('/^\+[1-9]\d{6,14}$/', $to) !== 1 => self::INVALID_NUMBER,
            $this->sentToday($to) >= (int) config('sms.daily_cap_per_number') => self::PER_NUMBER_LIMIT,
            $this->overDailyCap($segments) => self::DAILY_CAP,
            default => null,
        };

        if ($refused !== null) {
            $failed = $refused === self::INVALID_NUMBER;
            SmsUsage::record(SmsUsage::CAMPAIGN, $failed ? SmsUsage::FAILED : SmsUsage::SKIPPED, 0);

            return ['status' => $failed ? 'failed' : 'skipped', 'error' => $refused, 'segments' => $segments];
        }

        $result = $this->transport->send($to, $text);

        // Usage first, then the per-number count: if the count write fails, the
        // day's cap still includes this message instead of undercounting it.
        SmsUsage::record(SmsUsage::CAMPAIGN, $result->accepted ? SmsUsage::SENT : SmsUsage::FAILED, $result->accepted ? $segments : 0);

        if ($result->accepted) {
            $this->countSend($to);
        }

        return ['status' => $result->accepted ? 'sent' : 'failed', 'error' => $result->error, 'segments' => $segments];
    }

    private function counterKey(string $number): string
    {
        // Keyed hash, so the cache never holds the number itself.
        return 'sms-per-number|'.DisplayTime::now()->toDateString().'|'.hash_hmac('sha256', $number, (string) config('app.key'));
    }

    private function sentToday(string $number): int
    {
        return (int) Cache::get($this->counterKey($number), 0);
    }

    private function countSend(string $number): void
    {
        $key = $this->counterKey($number);

        Cache::add($key, 0, DisplayTime::now()->endOfDay()->addHour());
        Cache::increment($key);
    }

    /** A read, not a reservation: two parallel workers can both pass the last segment. */
    private function overDailyCap(int $segments): bool
    {
        $cap = (int) config('sms.campaign_daily_cap');

        return $cap > 0 && SmsUsage::segmentsSentOn(DisplayTime::now()->toDateString()) + $segments > $cap;
    }
}
