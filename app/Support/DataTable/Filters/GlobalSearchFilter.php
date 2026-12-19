<?php

declare(strict_types=1);

namespace App\Support\DataTable\Filters;

use App\Support\Search\Like;
use Illuminate\Database\Eloquent\Builder;
use Spatie\QueryBuilder\Filters\Filter;

/**
 * Applies a global "search" term across several columns with OR LIKE matching.
 *
 * Wired through Spatie's native filter convention, e.g. `?filter[search]=john`.
 *
 * @implements Filter<\Illuminate\Database\Eloquent\Model>
 */
final readonly class GlobalSearchFilter implements Filter
{
    /**
     * @param  array<int, string>  $columns
     */
    public function __construct(private array $columns) {}

    public function __invoke(Builder $query, mixed $value, string $property): void
    {
        $term = mb_trim(is_array($value) ? implode(',', $value) : (string) $value);

        if ($term === '' || $this->columns === []) {
            return;
        }

        Like::apply($query, $this->columns, $term);
    }
}
