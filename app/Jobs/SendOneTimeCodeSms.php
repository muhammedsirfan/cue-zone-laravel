<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\SmsTransport;
use App\Enums\OtpChannelEnum;
use App\Support\Otp\CodeStash;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Sends one code by SMS off the request thread, so a destination with an account
 * and one without answer at the same speed and a gateway failure lands in
 * `failed_jobs` instead of the response. The payload holds a {@see CodeStash}
 * key, never the code. A job with `$deliver` false does nothing, which keeps the
 * unknown destination's queue write identical to the real one's.
 *
 * Tried once: a retry could text the same code twice, and the user can ask again.
 */
final class SendOneTimeCodeSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $destination,
        public readonly string $codeKey,
        public readonly int $minutes,
        public readonly string $locale,
        public readonly bool $deliver = true,
    ) {}

    public function handle(SmsTransport $sms): void
    {
        if (! $this->deliver) {
            return;
        }

        // One unbroken run of digits, so LogSmsTransport masks it.
        $result = $sms->send($this->destination, __('Your verification code is :code. It expires in :minutes minutes.', [
            'code' => CodeStash::get($this->codeKey),
            'minutes' => $this->minutes,
        ], $this->locale));

        if ($result->accepted) {
            return;
        }

        Log::warning('The SMS transport refused a one-time code.', [
            'destination' => OtpChannelEnum::Sms->mask($this->destination),
            'error' => preg_replace('/\p{Nd}(?:[\s.\-]?\p{Nd}){3,}/u', '******', (string) $result->error),
        ]);

        throw new RuntimeException('The SMS transport refused a one-time code.');
    }
}
