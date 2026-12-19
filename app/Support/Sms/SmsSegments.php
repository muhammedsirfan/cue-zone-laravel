<?php

declare(strict_types=1);

namespace App\Support\Sms;

/** How many billed segments a text takes: GSM-7 when every character fits, otherwise UCS-2. */
final class SmsSegments
{
    private const string BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    private const string EXTENSION = "^{}\\[~]|€\f";

    /** @return array{encoding: 'gsm7'|'ucs2', segments: int} */
    public static function count(string $text): array
    {
        if (self::isGsm7($text)) {
            $costs = array_map(fn (string $char): int => str_contains(self::EXTENSION, $char) ? 2 : 1, mb_str_split($text));

            return ['encoding' => 'gsm7', 'segments' => self::fill($costs, 160, 153)];
        }

        // UTF-16 code units: an emoji outside the BMP takes two and cannot split.
        $costs = array_map(fn (string $char): int => mb_ord($char) > 0xFFFF ? 2 : 1, mb_str_split($text));

        return ['encoding' => 'ucs2', 'segments' => self::fill($costs, 70, 67)];
    }

    public static function isGsm7(string $text): bool
    {
        // A stray lead byte would otherwise match inside a multibyte GSM character.
        if (! mb_check_encoding($text, 'UTF-8')) {
            return false;
        }

        return array_all(mb_str_split($text), fn (string $char): bool => str_contains(self::BASIC, $char) || str_contains(self::EXTENSION, $char));
    }

    /**
     * Greedy fill: a character that does not fit the rest of a segment starts the next one.
     *
     * @param  list<int>  $costs
     */
    private static function fill(array $costs, int $single, int $multi): int
    {
        if (array_sum($costs) <= $single) {
            return 1;
        }

        $segments = 1;
        $used = 0;

        foreach ($costs as $cost) {
            if ($used + $cost > $multi) {
                $segments++;
                $used = 0;
            }

            $used += $cost;
        }

        return $segments;
    }
}
