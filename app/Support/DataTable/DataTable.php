<?php

declare(strict_types=1);

namespace App\Support\DataTable;

use App\Contracts\Panel;
use App\Models\User;
use App\Support\Audit\SecurityAudit;
use App\Support\DataTable\Filters\DateRangeFilter;
use App\Support\DataTable\Filters\GlobalSearchFilter;
use App\Support\DataTable\Filters\RangeFilter;
use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fluent wrapper around Spatie's QueryBuilder that produces a normalized,
 * Inertia-friendly payload for the frontend data-table.
 *
 * Reads Spatie's native query conventions: `filter[col]=`, `sort=col` / `sort=-col`,
 * `page=`, and a whitelisted `perPage=` page size.
 */
final class DataTable
{
    /**
     * Built lazily in {@see applyAllowed()} so any `tab[...]` selection can be
     * folded into the request's `filter[...]` bag *before* Spatie snapshots the
     * request (it copies request data at construction, so mutating it after
     * `QueryBuilder::for()` has no effect).
     */
    private QueryBuilder $builder;

    private ?Closure $transform = null;

    private int $defaultPerPage;

    /** @var array<int, int> */
    private array $perPageOptions;

    /**
     * Allowed filters/sorts/includes are accumulated and applied once at
     * execution time, because Spatie's allowed* setters replace (not append)
     * and validate the full request on every call.
     *
     * @var array<int, AllowedFilter|string>
     */
    private array $filters = [];

    /** @var array<int, AllowedSort|string> */
    private array $sorts = [];

    /** @var array<int, string> */
    private array $includes = [];

    private ?string $defaultSort = null;

    private ?string $savedViewsKey = null;

    private function __construct(private readonly Builder $subject)
    {
        $this->defaultPerPage = (int) config('datatable.default_per_page', 10);
        $this->perPageOptions = config('datatable.per_page_options', [10, 20, 30, 40, 50, 100]);
    }

    public static function for(Builder $subject): self
    {
        return new self($subject);
    }

    /**
     * @param  array<int, string|AllowedFilter>  $filters
     */
    public function allowedFilters(array $filters): self
    {
        $this->filters = [...$this->filters, ...$filters];

        return $this;
    }

    /**
     * Register a multi-column global search filter reachable via `filter[search]=`.
     *
     * @param  array<int, string>  $columns
     */
    public function globalSearch(array $columns, string $name = 'search'): self
    {
        $this->filters[] = AllowedFilter::callback(
            $name,
            new GlobalSearchFilter($columns)
        )->delimiter('');

        return $this;
    }

    /**
     * Register a numeric range filter reachable via `filter[col]=min,max`.
     */
    public function rangeFilter(string $column, ?string $name = null): self
    {
        // The third argument is the internal name. Without it the filter binds to
        // the PUBLIC name, so `rangeFilter('litres', 'volume')` queried a column
        // called `volume` and dropped `litres` entirely.
        $this->filters[] = AllowedFilter::callback(
            $name ?? $column,
            new RangeFilter(),
            $column
        );

        return $this;
    }

    /**
     * Register a date range filter reachable via `filter[col]=from,to` (Y-m-d).
     */
    public function dateRangeFilter(string $column, ?string $name = null): self
    {
        $this->filters[] = AllowedFilter::callback(
            $name ?? $column,
            new DateRangeFilter(),
            $column
        );

        return $this;
    }

    /**
     * @param  array<int, string|AllowedSort>  $sorts
     */
    public function allowedSorts(array $sorts): self
    {
        $this->sorts = [...$this->sorts, ...$sorts];

        return $this;
    }

    public function defaultSort(string $sort): self
    {
        $this->defaultSort = $sort;

        return $this;
    }

    /**
     * @param  array<int, string>  $includes
     */
    public function allowedIncludes(array $includes): self
    {
        $this->includes = [...$this->includes, ...$includes];

        return $this;
    }

    /**
     * @param  array<int, int>  $options
     */
    public function perPageOptions(array $options, ?int $default = null): self
    {
        $this->perPageOptions = $options;

        if ($default !== null) {
            $this->defaultPerPage = $default;
        }

        return $this;
    }

    /**
     * Ship the viewer's saved views for this table in the payload, as `views`.
     * Without the call the key is absent, so existing tables are unchanged.
     */
    public function savedViews(string $tableKey): self
    {
        $this->savedViewsKey = $tableKey;

        return $this;
    }

    public function transform(Closure $callback): self
    {
        $this->transform = $callback;

        return $this;
    }

    /**
     * @return array{
     *     rows: array<int, mixed>,
     *     meta: array{currentPage: int, perPage: int, lastPage: int, total: int, from: int|null, to: int|null, perPageOptions: array<int, int>},
     *     state: array{filter: array<string, mixed>, tab: array<string, mixed>, sort: string|null, page: int, perPage: int},
     *     views?: array<int, array{uuid: string, name: string, state: array<string, mixed>, shared: bool, mine: bool}>,
     *     viewsKey?: string
     * }
     */
    public function toArray(): array
    {
        $perPage = $this->resolvePerPage();

        // Capture the user-facing query state *before* `applyAllowed()` folds any
        // `tab[...]` selection into the `filter[...]` bag. This keeps `state.filter`
        // (which drives the toolbar's active-filter count / reset) free of the tab,
        // while `state.tab` reports the selected tab back to the frontend.
        $originalFilter = (array) request()->query('filter', []);
        $originalTab = (array) request()->query('tab', []);
        $originalQuery = request()->query();

        $this->applyAllowed();

        /** @var LengthAwarePaginator $paginator */
        $paginator = $this->builder
            ->paginate($perPage)
            ->appends($originalQuery);

        // Asking past the end (e.g. the last page after its rows were all
        // deleted) must not render an empty table: re-paginate on the last
        // page that still has rows.
        if ($paginator->currentPage() > $paginator->lastPage() && $paginator->lastPage() >= 1) {
            $paginator = $this->builder
                ->paginate($perPage, ['*'], 'page', $paginator->lastPage())
                ->appends($originalQuery);
        }

        $rows = $this->transform instanceof Closure
            ? collect($paginator->items())->map($this->transform)->values()->all()
            : $paginator->items();

        $payload = [
            'rows' => $rows,
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'perPage' => $paginator->perPage(),
                'lastPage' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'perPageOptions' => $this->perPageOptions,
            ],
            'state' => [
                'filter' => $originalFilter,
                'tab' => $originalTab,
                'sort' => request()->query('sort'),
                'page' => $paginator->currentPage(),
                'perPage' => $perPage,
            ],
        ];

        $views = $this->savedViewsPayload();

        return $views === null ? $payload : [...$payload, 'views' => $views, 'viewsKey' => $this->savedViewsKey];
    }

    /**
     * Stream the full filtered/sorted result set (no pagination) as a CSV
     * download, honouring the same `filter[...]` and `sort` query params as the
     * on-screen table. Rows are chunked so large exports stay memory-safe.
     *
     * @param  array<string, string>  $columns  attribute (dot-notation) => header label
     */
    public function toCsv(string $filename, array $columns): StreamedResponse
    {
        $this->applyAllowed();
        $this->recordExport('csv');

        $builder = $this->builder;
        $transform = $this->transform;
        $eagerLoads = $this->subject->getEagerLoads();

        return response()->streamDownload(function () use ($builder, $columns, $transform, $eagerLoads): void {
            $handle = fopen('php://output', 'wb');
            CsvWriter::write($handle, array_values($columns));

            // cursor(), not chunk(): chunk() pages with LIMIT/OFFSET, so row N
            // costs the database N rows of skipping. cursor() streams the whole
            // result from one query and — unlike lazyById() — keeps the sort the
            // user actually asked for rather than forcing primary-key order.
            // Eloquent's cursor() never eager-loads, so the relation each row
            // is rendered with must be loaded onto the buffered chunk of 500.
            foreach ($builder->cursor()->chunk(500) as $chunk) {
                $models = new \Illuminate\Database\Eloquent\Collection($chunk->all());

                if ($eagerLoads !== []) {
                    $models->load($eagerLoads);
                }

                foreach ($models as $record) {
                    $row = $transform instanceof Closure ? $transform($record) : $record;

                    $line = array_map(
                        fn (string $attribute): string => CsvWriter::cell(data_get($row, $attribute)),
                        array_keys($columns),
                    );

                    CsvWriter::write($handle, $line);
                }
            }

            fclose($handle);
        }, "{$filename}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Download the full filtered/sorted result set as an `.xlsx` file via Laravel
     * Excel, honouring the same `filter[...]` and `sort` query params. Rows stream
     * lazily (see {@see DataTableExport}) so large exports stay memory-safe.
     *
     * @param  array<string, string>  $columns  attribute (dot-notation) => header label
     */
    public function toXlsx(string $filename, array $columns): BinaryFileResponse
    {
        $this->applyAllowed();
        $this->recordExport('xlsx');

        $eagerLoads = $this->subject->getEagerLoads();

        return Excel::download(
            new DataTableExport($this->builder, $columns, $this->transform, $eagerLoads),
            "{$filename}.xlsx",
        );
    }

    /**
     * The figures for the view the table shows (tab, filters and search), in one statement over the same filtered
     * rows. A figure whose denominator is zero or that has no value is left out; an empty view has no figures.
     *
     * @param  list<ListFigure>  $figures
     * @return list<array{key: string, label: string, kind: 'count'|'moment'|'money'|'average', value: float|int|string, of: int|null, of_hint: string|null}>
     */
    public function summary(array $figures): array
    {
        $this->applyAllowed();

        $selects = ['count(*) as total'];
        $bindings = [];

        foreach ($figures as $index => $figure) {
            $selects[] = match (true) {
                $figure->isMoment => "min(case when {$figure->when} then {$figure->column} end) as v{$index}",
                $figure->isAverage => "avg({$figure->column}) as v{$index}",
                $figure->isSum => "coalesce(sum(case when {$figure->when} then {$figure->column} else 0 end), 0) as v{$index}",
                default => "coalesce(sum(case when {$figure->when} then 1 else 0 end), 0) as v{$index}",
            };
            $bindings = [...$bindings, ...$figure->bindings];

            if ($figure->of !== null) {
                $selects[] = "coalesce(sum(case when {$figure->of} then 1 else 0 end), 0) as o{$index}";
                $bindings = [...$bindings, ...$figure->ofBindings];
            }
        }

        $row = (array) DB::query()
            ->fromSub($this->builder->clone()->toBase()->reorder(), 'summary_rows')
            ->selectRaw(implode(', ', $selects), $bindings)
            ->first();

        if ((int) $row['total'] === 0) {
            return [];
        }

        $resolved = [];

        foreach ($figures as $index => $figure) {
            $value = $row["v{$index}"];
            $of = $figure->of === null ? null : (int) $row["o{$index}"];

            if ($value === null || $of === 0) {
                continue;
            }

            $resolved[] = [
                'key' => $figure->key,
                'label' => $figure->label,
                'kind' => match (true) {
                    $figure->isMoment => 'moment',
                    $figure->isSum => 'money',
                    $figure->isAverage => 'average',
                    default => 'count',
                },
                'value' => match (true) {
                    $figure->isMoment => Date::parse($value, 'UTC')->toIso8601String(),
                    $figure->isSum => $this->minorUnitsToDecimal((int) $value, $figure->decimals),
                    $figure->isAverage => round((float) $value, 1),
                    default => (int) $value,
                },
                'of' => $of,
                'of_hint' => $figure->ofHint,
            ];
        }

        return $resolved;
    }

    private function minorUnitsToDecimal(int $minor, int $decimals): string
    {
        if ($decimals === 0) {
            return (string) $minor;
        }

        $scale = 10 ** $decimals;
        $sign = $minor < 0 ? '-' : '';

        return sprintf('%s%d.%0'.$decimals.'d', $sign, intdiv(abs($minor), $scale), abs($minor) % $scale);
    }

    /**
     * Audit who exported which table: the filter names and the row count, never
     * the filter values, which are whatever the user typed into a search box.
     * Names and sort are safe to record because Spatie has already rejected
     * any that are not allowed.
     */
    private function recordExport(string $format): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return;
        }

        SecurityAudit::record($this->subject->getModel()->getTable().'.exported', $user, [
            'format' => $format,
            'filters' => array_keys((array) request()->query('filter', [])),
            'sort' => request()->query('sort'),
            'rows' => $this->builder->count(),
        ]);
    }

    /**
     * Apply the accumulated allowed filters/sorts/includes to the builder.
     * Spatie's `allowed*` setters replace (not append) and validate the full
     * request, so they must run exactly once at execution time.
     */
    private function applyAllowed(): void
    {
        // Fold the tab selection into `filter[...]` first, then build the Spatie
        // QueryBuilder so it snapshots the request *with* the tab already applied.
        $filter = request()->query('filter');
        $this->applyTabSelection();
        $this->builder = QueryBuilder::for($this->subject);

        if ($this->filters !== []) {
            $this->builder->allowedFilters(...$this->filters);
        }
        if ($this->sorts !== []) {
            $this->builder->allowedSorts(...$this->sorts);
        }
        if ($this->includes !== []) {
            $this->builder->allowedIncludes(...$this->includes);
        }
        if ($this->defaultSort !== null) {
            $this->builder->defaultSort($this->defaultSort);
        }

        // Spatie has applied the filters by now. Put the user's own `filter[...]`
        // back, so a later `toArray()` on the same request (a summary resolved
        // before the rows) does not read the tab as a column filter.
        $filter === null ? request()->query->remove('filter') : request()->query->set('filter', $filter);
    }

    /**
     * Fold the tab selection (`tab[col]=value`) into the `filter[col]=value` bag
     * that Spatie reads, but only for columns that are already whitelisted as
     * allowed filters. This lets a tab reuse the existing filter machinery for the
     * actual query while staying a separate, uncounted query param on the URL.
     */
    private function applyTabSelection(): void
    {
        /** @var array<string, mixed> $tab */
        $tab = (array) request()->query('tab', []);

        if ($tab === []) {
            return;
        }

        $allowed = $this->allowedFilterNames();
        $inject = array_filter(
            $tab,
            fn (string $column): bool => in_array($column, $allowed, true),
            ARRAY_FILTER_USE_KEY,
        );

        if ($inject === []) {
            return;
        }

        /** @var array<string, mixed> $filter */
        $filter = (array) request()->query('filter', []);
        request()->query->set('filter', [...$filter, ...$inject]);
    }

    /**
     * Names of every registered allowed filter (the tab whitelist).
     *
     * @return array<int, string>
     */
    private function allowedFilterNames(): array
    {
        return array_map(
            fn (AllowedFilter|string $filter): string => $filter instanceof AllowedFilter
                ? $filter->getName()
                : $filter,
            $this->filters,
        );
    }

    /**
     * @return array<int, array{uuid: string, name: string, state: array<string, mixed>, shared: bool, mine: bool}>|null
     */
    private function savedViewsPayload(): ?array
    {
        $user = auth()->user();
        $panel = $user?->panel();

        if ($this->savedViewsKey === null || ! $user instanceof User || ! $panel instanceof Panel) {
            return null;
        }

        return SavedViews::forTable($user, $panel, $this->savedViewsKey, $this->allowedFilterNames(), $this->allowedSortNames());
    }

    /**
     * @return array<int, string>
     */
    private function allowedSortNames(): array
    {
        return array_map(
            fn (AllowedSort|string $sort): string => $sort instanceof AllowedSort ? $sort->getName() : $sort,
            $this->sorts,
        );
    }

    private function resolvePerPage(): int
    {
        $requested = (int) request()->integer('perPage', $this->defaultPerPage);

        return in_array($requested, $this->perPageOptions, true)
            ? $requested
            : $this->defaultPerPage;
    }
}
