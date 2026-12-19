<?php

declare(strict_types=1);

namespace App\Support\Exports;

use App\Contracts\QueuedExport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * A {@see QueuedExport} whose filters and sorts are declared once and shared
 * with the table's controller, so the on-screen table, the streamed download and
 * the queued file filter identically.
 *
 * The query is built from a request made here out of the stored filters, never
 * from the request in flight: a job has none, and the session user is not the
 * one to trust once the work has left the request.
 *
 * @template TModel of Model
 */
abstract class TableExport implements QueuedExport
{
    /**
     * @return array<int, AllowedFilter|string>
     */
    abstract public function filters(): array;

    /**
     * @return array<int, AllowedSort|string>
     */
    abstract public function sorts(): array;

    /**
     * Everything this user may export, before any filter.
     *
     * @return Builder<TModel>
     */
    abstract public function base(User $user): Builder;

    final public function defaultSort(): string
    {
        return '-id';
    }

    /**
     * @return QueryBuilder<TModel>
     */
    final public function query(User $user, array $filters, ?string $sort): QueryBuilder
    {
        $request = Request::create('/', 'GET', array_filter(
            ['filter' => $filters, 'sort' => $sort],
            static fn (mixed $value): bool => $value !== null && $value !== [],
        ));

        return QueryBuilder::for($this->base($user), $request)
            ->allowedFilters(...$this->filters())
            ->allowedSorts(...$this->sorts())
            ->defaultSort($this->defaultSort());
    }
}
