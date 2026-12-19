<?php

declare(strict_types=1);

namespace App\Support\DataTable;

use DateTimeInterface;

/**
 * The one place a spreadsheet cell is rendered and a CSV line is written, shared
 * by the streamed download and the queued file so the two cannot drift.
 */
final class CsvWriter
{
    /** Lets Excel read the file as UTF-8 instead of the system code page. */
    public const string BOM = "\xEF\xBB\xBF";

    /**
     * Render one value for a spreadsheet cell.
     *
     * Both callers are exports, so this is also where formula injection is
     * neutralised: a cell beginning `=`, `+`, `-` or `@` is executed by Excel,
     * Numbers and LibreOffice on open. Cells are built from user-controlled text
     * — a profile name, a device name, a campaign title — so without this an
     * ordinary user could set their name to `=HYPERLINK(...)` and have it run
     * inside an administrator's audit export, reading adjacent cells.
     */
    public static function cell(mixed $value): string
    {
        return self::neutralizeFormula(match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_array($value) => (string) json_encode($value),
            default => (string) $value,
        });
    }

    /**
     * @param  resource  $handle
     * @param  array<int, string>  $cells
     */
    public static function write($handle, array $cells): void
    {
        // escape: '' is RFC 4180. PHP's legacy default turns a value ending in a
        // backslash into an escaped quote, shifting every later column.
        fputcsv($handle, $cells, escape: '');
    }

    /**
     * Prefix a leading formula trigger with an apostrophe, which every
     * spreadsheet reads as "the rest is literal text".
     *
     * Numbers are left alone, so a negative amount stays a number rather than
     * becoming the string `'-5`.
     */
    private static function neutralizeFormula(string $value): string
    {
        // Numbers stay numbers; a run of dashes is a placeholder, not a formula.
        if ($value === '' || is_numeric($value) || preg_match('/^[-\s]+$/', $value) === 1) {
            return $value;
        }

        // Trimmed first: leading whitespace does not stop a spreadsheet treating
        // what follows as a formula, so " =HYPERLINK(...)" has to trigger too.
        $trimmed = mb_ltrim($value);

        return $trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)
            ? "'".$value
            : $value;
    }
}
