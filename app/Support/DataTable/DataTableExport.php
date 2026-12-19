<?php

declare(strict_types=1);

namespace App\Support\DataTable;

use Closure;
use Generator;
use Illuminate\Database\Eloquent\Collection;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Generic Laravel Excel export driven by the same column map and (optional)
 * row transform as {@see DataTable}. Rows are streamed lazily so large exports
 * stay memory-safe. Used by `DataTable::toXlsx()`.
 */
final readonly class DataTableExport implements FromGenerator, WithHeadings, WithMapping
{
    /**
     * @param  QueryBuilder  $builder  the filtered/sorted query
     * @param  array<string, string>  $columns  attribute (dot-notation) => header label
     * @param  (Closure(mixed): mixed)|null  $transform
     * @param  array<string, mixed>  $eagerLoads  relations to eager-load on each chunk
     */
    public function __construct(
        private QueryBuilder $builder,
        private array $columns,
        private ?Closure $transform = null,
        private array $eagerLoads = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return array_values($this->columns);
    }

    public function generator(): Generator
    {
        // cursor() streams from a single query; lazy() pages with LIMIT/OFFSET,
        // which gets quadratically more expensive the further into the export it
        // gets. cursor() also preserves the user's chosen sort.
        // Eloquent's cursor() never eager-loads, so the relation each row
        // is rendered with must be loaded onto the buffered chunk of 500.
        foreach ($this->builder->cursor()->chunk(500) as $chunk) {
            $models = new Collection($chunk->all());

            if ($this->eagerLoads !== []) {
                $models->load($this->eagerLoads);
            }

            foreach ($models as $record) {
                yield $record;
            }
        }
    }

    /**
     * @return array<int, string>
     */
    public function map(mixed $record): array
    {
        $row = $this->transform instanceof Closure ? ($this->transform)($record) : $record;

        return array_map(
            fn (string $attribute): string => CsvWriter::cell(data_get($row, $attribute)),
            array_keys($this->columns),
        );
    }
}
