<?php

declare(strict_types=1);

namespace App\Support\Sms;

use App\Contracts\SmsTransport;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Local driver: writes the masked number and text, nothing else. A verification
 * code in a log file is a credential, so every run of 4 or more digits (any
 * script, spaces, dashes and dots allowed between them) and every token of 4 or
 * more characters holding two digits is masked, and the number keeps only its
 * leading `+` and last 2 characters.
 */
final class LogSmsTransport implements SmsTransport
{
    private const array CODE_PATTERNS = [
        '/\p{Nd}(?:[\s.\-]?\p{Nd}){3,}/u',
        '/\b(?=\w*\p{Nd}\w*\p{Nd})\w{4,}\b/u',
    ];

    public function send(string $toE164, string $text): SmsResult
    {
        Log::info('sms.sent', [
            'to' => (str_starts_with($toE164, '+') ? '+' : '').'****'.mb_substr($toE164, -2),
            'text' => (string) preg_replace(self::CODE_PATTERNS, '******', $text),
            'length' => mb_strlen($text),
        ]);

        return SmsResult::accepted('log-'.Str::uuid());
    }
}
