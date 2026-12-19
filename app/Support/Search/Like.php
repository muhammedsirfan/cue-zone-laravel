<?php

declare(strict_types=1);

namespace App\Support\Search;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A LIKE match across columns that treats the term literally.
 */
final class Like
{
    /**
     * Escapes `%`, `_` and the backslash so a typed wildcard matches itself.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, array $columns, string $term): Builder
    {
        $pattern = '%'.addcslashes($term, '\\%_').'%';

        return $query->where(function (Builder $inner) use ($columns, $pattern): void {
            foreach ($columns as $column) {
                $inner->orWhere($column, 'like', $pattern);
            }
        });
    }
}
