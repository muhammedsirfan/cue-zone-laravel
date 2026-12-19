<?php

declare(strict_types=1);

namespace App\Mail;

use App\Support\Otp\CodeStash;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent from {@see \App\Jobs\SendOneTimeCodeEmail}, whose payload (jobs and
 * failed_jobs rows, kept for days) holds a cache key and never the code: the
 * code is read back, encrypted, when the mail renders, and leaves the cache
 * with the code itself.
 */
final class OneTimeCodeMail extends Mailable
{
    public function __construct(public readonly string $codeKey, public readonly int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.code.subject'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.one-time-code', with: ['code' => CodeStash::get($this->codeKey), 'minutes' => $this->minutes]);
    }
}
