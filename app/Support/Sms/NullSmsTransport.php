<?php

declare(strict_types=1);

namespace App\Support\Sms;

use App\Contracts\SmsTransport;

/** For a project that sends no SMS: every send fails with a clear error, and nothing is logged. */
final class NullSmsTransport implements SmsTransport
{
    public function send(string $toE164, string $text): SmsResult
    {
        return SmsResult::failed('SMS is not configured');
    }
}
