<?php

declare(strict_types=1);

namespace App\Support\Search;

use App\Contracts\SearchSource;

/**
 * The registry of palette search sources, read from `config('search.sources')`.
 */
final class SearchSources
{
    /**
     * @return list<SearchSource>
     */
    public static function all(): array
    {
        return array_values(array_map(
            static fn (string $class): SearchSource => app($class),
            (array) config('search.sources', []),
        ));
    }
}
