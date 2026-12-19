<?php

declare(strict_types=1);

namespace App\Support;

final class Direction
{
    /** Base language subtags written right to left. */
    private const array RTL_LANGUAGES = ['ar', 'arc', 'ckb', 'dv', 'fa', 'he', 'ps', 'sd', 'ug', 'ur', 'yi'];

    public static function of(string $locale): string
    {
        $language = mb_strtolower(preg_split('/[-_]/', $locale)[0]);

        return in_array($language, self::RTL_LANGUAGES, true) ? 'rtl' : 'ltr';
    }
}
