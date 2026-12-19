<?php

declare(strict_types=1);

namespace App\Support\DataTable;

/**
 * One figure of a list's summary strip, as SQL over the rows the list shows: {@see DataTable::summary()} folds every
 * figure into one select. The `when` and `of` conditions are trusted SQL fragments over the list's columns, never user input.
 */
final readonly class ListFigure
{
    /**
     * @param  list<mixed>  $bindings
     * @param  list<mixed>  $ofBindings
     */
    private function __construct(
        public string $key,
        public string $label,
        public bool $isMoment,
        public string $when,
        public array $bindings,
        public ?string $of,
        public array $ofBindings,
        public ?string $column = null,
        public ?string $ofHint = null,
        public bool $isSum = false,
        public bool $isAverage = false,
        public int $decimals = 0,
    ) {}

    /**
     * Rows matching `when`, out of the rows matching `of` (every row in view when omitted). The figure is left out
     * when that denominator is zero. `ofHint` is a translation key with `:total` naming what the denominator counts.
     *
     * @param  list<mixed>  $bindings
     * @param  list<mixed>  $ofBindings
     */
    public static function count(string $key, string $label, string $when = '1 = 1', array $bindings = [], ?string $of = null, array $ofBindings = [], ?string $ofHint = null): self
    {
        return new self($key, $label, false, $when, $bindings, $of, $ofBindings, ofHint: $ofHint);
    }

    /**
     * The earliest `column` among the rows matching `when`; left out when none match.
     *
     * @param  list<mixed>  $bindings
     */
    public static function oldest(string $key, string $label, string $column, string $when = '1 = 1', array $bindings = []): self
    {
        return new self($key, $label, true, $when, $bindings, null, [], $column);
    }

    /**
     * The total of an integer money `column` held in minor units (`decimals` places) among the rows matching `when`,
     * sent as a decimal string. It is 0 when none match.
     *
     * @param  list<mixed>  $bindings
     */
    public static function sum(string $key, string $label, string $column, string $when = '1 = 1', array $bindings = [], int $decimals = 2): self
    {
        return new self($key, $label, false, $when, $bindings, null, [], $column, isSum: true, decimals: $decimals);
    }

    /**
     * The mean of a numeric `column` over the rows in view, rounded to one decimal and counted `of` the rows that have
     * a value. The figure is left out when none do.
     */
    public static function average(string $key, string $label, string $column, ?string $ofHint = null): self
    {
        return new self($key, $label, false, '1 = 1', [], "{$column} is not null", [], $column, $ofHint, isAverage: true);
    }
}
