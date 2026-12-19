<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Database\Connection;

/**
 * Adds persisted drag-and-drop ordering to a model via a `position` column.
 *
 * The model's table must have an unsigned integer `position` column. Wire the
 * frontend data-table's `onReorder(orderedIds)` callback to a controller action
 * that calls `Model::applyOrder($orderedIds)`.
 */
trait Reorderable
{
    public static function bootReorderable(): void
    {
        // New records append to the end so they always have a distinct position.
        static::creating(function ($model): void {
            if (empty($model->position)) {
                // Read the table, not the model: a soft-deleted row still holds
                // its slot, and the model's scopes would hide it from max().
                $model->position = (int) $model->getConnection()
                    ->table($model->getTable())
                    ->max('position') + 1;
            }
        });
    }

    /**
     * Persist a new order for a subset of rows (e.g. one page) without
     * disturbing rows outside that subset.
     *
     * The reordered ids reuse the position "slots" they already occupy — the
     * set of their current positions, in ascending order — so a drag on page 2
     * cannot collide with page 1's positions.
     *
     * Pass `$descending = true` when the table is sorted by `-position`, so the
     * first (top) id receives the largest slot and the drag order survives a
     * refresh.
     *
     * @param  array<int, int|string>  $orderedIds
     */
    public static function applyOrder(array $orderedIds, bool $descending = false): void
    {
        $orderedIds = array_values(array_unique($orderedIds));

        if ($orderedIds === []) {
            return;
        }

        $model = new static();
        $connection = $model->getConnection();
        $table = $model->getTable();
        // Match rows by the public route key (uuid when the model exposes one),
        // so the frontend never sends raw primary keys.
        $keyName = $model->getRouteKeyName();

        $connection->transaction(function () use ($connection, $table, $keyName, $orderedIds, $descending): void {
            $slots = self::currentSlots($connection, $table, $keyName, $orderedIds);

            // Rows written past the model keep the column default, so a whole
            // page can share one slot — reusing those would write the same
            // position back to every row and lose the drag. Heal the table once.
            if (count(array_unique($slots)) !== count($slots)) {
                self::resequencePositions($connection, $table, $keyName);
                $slots = self::currentSlots($connection, $table, $keyName, $orderedIds);
            }

            $positions = array_values($slots);

            if ($descending) {
                $positions = array_reverse($positions);
            }

            // Ids the table no longer holds (a stale page, a deleted row) drop
            // out here rather than being handed an invented slot.
            $keys = array_values(array_filter(
                $orderedIds,
                static fn (int|string $id): bool => array_key_exists($id, $slots)
            ));

            self::writePositions($connection, $table, $keyName, array_combine($keys, $positions));
        });
    }

    public function initializeReorderable(): void
    {
        // Only extend an explicit fillable list, exactly as HasUuid does:
        // pushing onto an empty one would flip an otherwise-unguarded model
        // into fillable-mode and drop every other attribute on create.
        if ($this->fillable !== [] && ! in_array('position', $this->fillable, true)) {
            $this->fillable[] = 'position';
        }
    }

    /**
     * The positions currently held by the given rows, keyed by route key and
     * ordered by the slot each one occupies.
     *
     * @param  array<int, int|string>  $orderedIds
     * @return array<int|string, int>
     */
    private static function currentSlots(Connection $connection, string $table, string $keyName, array $orderedIds): array
    {
        return $connection->table($table)
            ->whereIn($keyName, $orderedIds)
            ->orderBy('position')
            ->orderBy($keyName)
            ->pluck('position', $keyName)
            ->map(static fn (mixed $position): int => (int) $position)
            ->all();
    }

    /**
     * Give every row in the table a distinct position, preserving the order
     * they already read in.
     */
    private static function resequencePositions(Connection $connection, string $table, string $keyName): void
    {
        $keys = $connection->table($table)
            ->orderBy('position')
            ->orderBy($keyName)
            ->pluck($keyName)
            ->all();

        $positions = [];

        foreach ($keys as $index => $key) {
            $positions[$key] = $index + 1;
        }

        self::writePositions($connection, $table, $keyName, $positions);
    }

    /**
     * @param  array<int|string, int>  $positions  New position, keyed by route key.
     */
    private static function writePositions(Connection $connection, string $table, string $keyName, array $positions): void
    {
        if ($positions === []) {
            return;
        }

        $grammar = $connection->getQueryGrammar();
        $wrappedTable = $grammar->wrapTable($table);
        $wrappedKey = $grammar->wrap($keyName);
        $wrappedPosition = $grammar->wrap('position');

        // One CASE statement rather than an UPDATE per row: a 100-row page was
        // 100 round-trips. Chunked so a full-table resequence cannot outgrow
        // the placeholder limit. Ids are bound as parameters, never interpolated.
        foreach (array_chunk($positions, 500, true) as $chunk) {
            $cases = '';
            $bindings = [];

            foreach ($chunk as $key => $position) {
                $cases .= ' WHEN ? THEN ?';
                $bindings[] = $key;
                $bindings[] = $position;
            }

            $connection->update(
                "update {$wrappedTable} set {$wrappedPosition} = CASE {$wrappedKey}{$cases} END where {$wrappedKey} in (".
                implode(', ', array_fill(0, count($chunk), '?')).')',
                [...$bindings, ...array_keys($chunk)]
            );
        }
    }
}
