<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * What an SMS campaign will use: recipients, billed segments per message and
 * in total, and whether the cap of its send day allows it. No cost or balance;
 * those belong to the project's gateway.
 */
final readonly class CampaignSmsEstimate
{
    public const string DAILY_CAP = 'daily_cap';

    /**
     * @param  'gsm7'|'ucs2'  $encoding
     * @param  int|null  $dailyRemaining  Segments left on the send day, null when the cap is off.
     */
    public function __construct(
        public int $recipients,
        public string $encoding,
        public int $segments,
        public int $totalSegments,
        public string $sendDay,
        public ?int $dailyRemaining,
        public ?string $refusal,
    ) {}

    /**
     * @return array{recipients: int, encoding: string, segments: int, total_segments: int, send_day: string, daily_remaining: int|null, refusal: string|null}
     */
    public function toArray(): array
    {
        return [
            'recipients' => $this->recipients,
            'encoding' => $this->encoding,
            'segments' => $this->segments,
            'total_segments' => $this->totalSegments,
            'send_day' => $this->sendDay,
            'daily_remaining' => $this->dailyRemaining,
            'refusal' => $this->refusal,
        ];
    }
}
