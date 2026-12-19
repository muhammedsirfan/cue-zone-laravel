<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Support\Str;

enum OtpChannelEnum: string
{
    case Email = 'email';
    case Sms = 'sms';

    /** The one form a destination is hashed, looked up and capped under. */
    public function normalise(string $destination): string
    {
        $destination = mb_trim($destination);

        return $this === self::Email
            ? Str::lower($destination)
            : (string) preg_replace('/[^\d+]/', '', $destination);
    }

    /** Whether a {@see normalise()}d destination is one a code can be sent to. */
    public function accepts(string $destination): bool
    {
        return $this === self::Email
            ? filter_var($destination, FILTER_VALIDATE_EMAIL) !== false
            : preg_match('/^\+[1-9]\d{6,14}$/', $destination) === 1;
    }

    /** The destination as a challenge shows it, so an answer never carries the full address or number. */
    public function mask(string $destination): string
    {
        if ($this === self::Email) {
            [$local, $domain] = explode('@', $destination, 2) + [1 => ''];

            return mb_substr($local, 0, 1).'***@'.$domain;
        }

        return '••••'.mb_substr($destination, -2);
    }
}
