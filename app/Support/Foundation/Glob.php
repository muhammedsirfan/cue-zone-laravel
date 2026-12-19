<?php

declare(strict_types=1);

namespace App\Support\Foundation;

/**
 * Path matching for glob lists such as the starter manifest.
 *
 * First-party rather than `fnmatch()` because those lists lean on `**`, which
 * fnmatch cannot express.
 *
 * Supported: `*` (one segment), `**` (any depth), `?` (one character), and
 * `{a,b}` alternatives. Everything else is literal.
 */
final class Glob
{
    /** Compiled patterns, keyed by the glob. */
    private static array $compiled = [];

    public static function matches(string $pattern, string $path): bool
    {
        return preg_match(self::compile($pattern), self::normalise($path)) === 1;
    }

    /**
     * @param  iterable<string>  $patterns
     */
    public static function matchesAny(iterable $patterns, string $path): bool
    {
        foreach ($patterns as $pattern) {
            if (self::matches($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    private static function normalise(string $path): string
    {
        return mb_ltrim(str_replace('\\', '/', $path), './');
    }

    private static function compile(string $pattern): string
    {
        return self::$compiled[$pattern] ??= self::build(self::normalise($pattern));
    }

    private static function build(string $pattern): string
    {
        $regex = '';
        $length = mb_strlen($pattern);

        for ($i = 0; $i < $length; $i++) {
            $char = mb_substr($pattern, $i, 1);

            $regex .= match (true) {
                // `**/` spans any number of directories, including none, so
                // `resources/**/x` matches `resources/x` as well as a nested one.
                $char === '*' && mb_substr($pattern, $i + 1, 2) === '*/' => self::consume($i, 2).'(?:.*/)?',
                $char === '*' && mb_substr($pattern, $i + 1, 1) === '*' => self::consume($i, 1).'.*',
                // A single star stops at a separator, so `config/*.php` does not
                // reach into `config/project/`.
                $char === '*' => '[^/]*',
                $char === '?' => '[^/]',
                $char === '{' => '(?:',
                $char === '}' => ')',
                $char === ',' => '|',
                default => preg_quote($char, '#'),
            };
        }

        return '#^'.$regex.'$#';
    }

    /**
     * Advance the cursor past characters already accounted for by the match arm.
     */
    private static function consume(int &$index, int $by): string
    {
        $index += $by;

        return '';
    }
}
