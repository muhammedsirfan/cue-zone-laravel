<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\ScrollMetadata;
use Inertia\ScrollProp;

/**
 * An activity list for a detail page: the newest {@see self::PER_PAGE} rows, and the next
 * page on `?<pageName>=N`, which the client's "Load more" appends to the rows it holds.
 *
 * Paging rides on the page's own route, so the page's authorization decides who sees any page
 * of the list; there is no second endpoint to guard. Give every list on one page its own
 * `$pageName`. Rows carry a unique `$matchOn` field, so a row that shifts to the next page while new rows
 * arrive replaces its twin on the client instead of showing twice. Nothing is queried when a partial reload leaves the list out.
 */
final class PagedActivity
{
    public const int PER_PAGE = 10;

    /**
     * @param  Builder<*>|Relation<*, *, *>  $query  already ordered, newest first
     * @param  Closure(mixed): array<string, mixed>  $shape
     * @return ScrollProp<mixed>
     */
    public static function query(Builder|Relation $query, string $pageName, Closure $shape, string $matchOn): ScrollProp
    {
        return self::scroll(static fn (): LengthAwarePaginator => $query->paginate(self::PER_PAGE, ['*'], $pageName)->through($shape), $matchOn);
    }

    /**
     * For a list merged from several sources, which a single query cannot order. The rows are
     * built in full, sorted newest first by their `at` instant (ties keep the order given), and
     * sliced, so keep it to lists a record only ever has dozens of.
     *
     * @param  Closure(): Collection<*, *>  $rows  each with an `at` instant and a unique `key`
     * @return ScrollProp<mixed>
     */
    public static function rows(Closure $rows, string $pageName, string $matchOn = 'key'): ScrollProp
    {
        return self::scroll(static function () use ($rows, $pageName): LengthAwarePaginator {
            $all = $rows()->sortByDesc(static fn (array $row): int => (int) strtotime((string) $row['at']))->values();
            $page = Paginator::resolveCurrentPage($pageName);

            return new LengthAwarePaginator($all->forPage($page, self::PER_PAGE)->values(), $all->count(), self::PER_PAGE, $page, ['pageName' => $pageName]);
        }, $matchOn);
    }

    /**
     * @param  Closure(): LengthAwarePaginator<int, mixed>  $paginate
     * @return ScrollProp<mixed>
     */
    private static function scroll(Closure $paginate, string $matchOn): ScrollProp
    {
        $paginator = null;

        return Inertia::scroll(
            static function () use ($paginate, &$paginator): array {
                $paginator = $paginate();

                return [
                    'data' => $paginator->items(),
                    'total' => $paginator->total(),
                ];
            },
            metadata: static function () use (&$paginator): ScrollMetadata {
                return ScrollMetadata::fromPaginator($paginator);
            },
        )->matchOn("data.{$matchOn}");
    }
}
