<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\OneTimeCodeMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Mails one code off the request thread. The payload holds a
 * {@see \App\Support\Otp\CodeStash} key, never the code. A job with `$deliver`
 * false does nothing, which keeps an unknown address's queue and cache writes
 * identical to a real one's, like {@see SendOneTimeCodeSms}.
 *
 * Tried once: a retry could mail the same code twice, and the user can ask again.
 */
final class SendOneTimeCodeEmail implements ShouldQueue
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

    public function handle(): void
    {
        if ($this->deliver) {
            Mail::to($this->destination)->locale($this->locale)->send(new OneTimeCodeMail($this->codeKey, $this->minutes));
        }
    }
}
