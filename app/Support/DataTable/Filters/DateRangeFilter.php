<?php

declare(strict_types=1);

namespace App\Support\DataTable\Filters;

use App\Support\ViewerTimezone;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Builder;
use Spatie\QueryBuilder\Filters\Filter;

/**
 * Date range filter reachable via `?filter[col]=from,to` (each `Y-m-d`).
 *
 * Either bound may be omitted for an open-ended range: `from,` (>= from),
 * `,to` (<= to). A single date (no comma) matches that whole day.
 *
 * @implements Filter<\Illuminate\Database\Eloquent\Model>
 */
final class DateRangeFilter implements Filter
{
    public function __invoke(Builder $query, mixed $value, string $property): void
    {
        $raw = $this->rawValue($value, $property);
        [$from, $to] = $this->bounds($raw);

        // Bounds are emitted as plain datetime comparisons rather than
        // whereDate(). whereDate() wraps the column in SQL DATE(), which is
        // non-sargable — it silently defeated every index on the columns this
        // filter is applied to. Half-open upper bounds (< next midnight) keep the
        // range inclusive of the whole end day, matching the previous behaviour.
        //
        // Midnight is the VIEWER'S midnight, converted to UTC for the comparison:
        // the stored column is UTC, but "7 September" means their 7th. Bounding
        // on UTC midnight made a +05:30 viewer's "today" start at 05:30 and run
        // 5.5 hours into the next day.
        $column = $query->qualifyColumn($property);
        $lower = $from === null ? null : $this->parse($from);
        $upper = $to === null ? null : $this->parse($to);

        // A single date (no comma) filters that exact day.
        if ($lower instanceof CarbonImmutable && $to === null && ! str_contains($raw, ',')) {
            $query->where($column, '>=', $this->utc($lower->startOfDay()))
                ->where($column, '<', $this->utc($lower->addDay()->startOfDay()));

            return;
        }

        if ($lower instanceof CarbonImmutable) {
            $query->where($column, '>=', $this->utc($lower->startOfDay()));
        }

        if ($upper instanceof CarbonImmutable) {
            $query->where($column, '<', $this->utc($upper->addDay()->startOfDay()));
        }
    }

    /**
     * A viewer-local boundary as the UTC string the column stores.
     */
    private function utc(CarbonImmutable $moment): string
    {
        return $moment->utc()->toDateTimeString();
    }

    /**
     * An unreadable bound is dropped rather than passed to SQL, where it would
     * compare against NULL and silently match nothing.
     */
    private function parse(string $value): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($value, ViewerTimezone::zone());
        } catch (InvalidFormatException) {
            return null;
        }
    }

    /**
     * Read the raw request value so open-ended bounds keep their position
     * (`,2024-01-31` = upper bound only), which Spatie's splitting can drop.
     */
    private function rawValue(mixed $value, string $property): string
    {
        $raw = request()->input("filter.{$property}");

        if (! is_string($raw)) {
            return is_array($value) ? implode(',', $value) : (string) $value;
        }

        return $raw;
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function bounds(string $raw): array
    {
        $parts = explode(',', $raw);

        return [
            $this->clean($parts[0] ?? null),
            $this->clean($parts[1] ?? null),
        ];
    }

    private function clean(mixed $value): ?string
    {
        $value = mb_trim((string) $value);

        return $value === '' ? null : $value;
    }
}
