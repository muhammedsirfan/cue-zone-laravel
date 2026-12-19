<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Contracts\SmsTransport;
use App\Support\Sms\SmsResult;

/** Stands in for a project's real SMS driver. */
final class GatewaySmsTransport implements SmsTransport
{
    public function send(string $toE164, string $text): SmsResult
    {
        return SmsResult::accepted('gateway-1');
    }
}
