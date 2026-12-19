<?php

declare(strict_types=1);

namespace App\Support\DataTable\Filters;

use Illuminate\Database\Eloquent\Builder;
use Spatie\QueryBuilder\Filters\Filter;

/**
 * Numeric range filter reachable via `?filter[col]=min,max`.
 *
 * Either bound may be omitted for an open-ended range: `min,` (>= min),
 * `,max` (<= max). Applied as `WHERE col >= min AND col <= max`.
 *
 * @implements Filter<\Illuminate\Database\Eloquent\Model>
 */
final class RangeFilter implements Filter
{
    public function __invoke(Builder $query, mixed $value, string $property): void
    {
        [$min, $max] = $this->bounds($value, $property);

        if ($min !== null) {
            $query->where($property, '>=', $min);
        }

        if ($max !== null) {
            $query->where($property, '<=', $max);
        }
    }

    /**
     * Normalize the incoming value to a [min, max] pair of numbers or nulls.
     * Reads the raw request value so open-ended bounds keep their position
     * (`,5` = max only), which Spatie's comma-splitting can otherwise drop.
     *
     * @return array{0: float|int|null, 1: float|int|null}
     */
    private function bounds(mixed $value, string $property): array
    {
        $raw = request()->input("filter.{$property}");

        if (! is_string($raw)) {
            $raw = is_array($value) ? implode(',', $value) : (string) $value;
        }

        $parts = explode(',', $raw);

        return [
            $this->toNumber($parts[0] ?? null),
            $this->toNumber($parts[1] ?? null),
        ];
    }

    private function toNumber(mixed $value): float|int|null
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return $value + 0;
    }
}
