<?php

declare(strict_types=1);

namespace App\Support\DataTable;

use App\Contracts\Panel;
use App\Models\SavedTableView;
use App\Models\User;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * Reads the saved views a user may apply to one table.
 */
final class SavedViews
{
    /**
     * The user's own views plus shared views of the same panel and table, own
     * first, then by name.
     *
     * Filter, tab and sort names the table no longer allows are dropped here,
     * because Spatie answers an unknown one with a 400 and a view saved against an
     * older column set would otherwise break the list it is applied to. Names are
     * only ever removed, so a stored view cannot widen what the table returns.
     *
     * @param  array<int, string>  $allowedFilterNames
     * @param  array<int, string>  $allowedSortNames
     * @return array<int, array{uuid: string, name: string, state: array<string, mixed>, shared: bool, mine: bool}>
     */
    public static function forTable(User $user, Panel $panel, string $tableKey, array $allowedFilterNames, array $allowedSortNames = []): array
    {
        return SavedTableView::query()
            ->where('panel', $panel->value)
            ->where('table_key', $tableKey)
            // A shared view leaves the panel with its owner, whose role may have moved since it was stamped.
            ->where(fn (Builder $query) => $query->where('user_id', $user->id)->orWhere(
                fn (Builder $shared) => $shared->where('is_shared', true)
                    ->whereHas('user.roles', fn (Builder $roles) => $roles->where('panel', $panel->value)),
            ))
            ->orderByRaw('user_id = ? desc', [$user->id])
            ->orderBy('name')
            ->get()
            ->map(fn (SavedTableView $view): array => [
                'uuid' => $view->uuid,
                'name' => $view->name,
                'state' => self::sanitize($view->state, $allowedFilterNames, $allowedSortNames),
                'shared' => $view->is_shared,
                'mine' => $view->user_id === $user->id,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<int, string>  $allowedFilterNames
     * @param  array<int, string>  $allowedSortNames
     * @return array<string, mixed>
     */
    private static function sanitize(array $state, array $allowedFilterNames, array $allowedSortNames): array
    {
        foreach (['filter', 'tab'] as $key) {
            if (isset($state[$key]) && is_array($state[$key])) {
                $state[$key] = array_intersect_key($state[$key], array_flip($allowedFilterNames));
            }
        }

        if (isset($state['sort'])) {
            $state['sort'] = self::allowedSort((string) $state['sort'], $allowedSortNames);
        }

        return $state;
    }

    /**
     * @param  array<int, string>  $allowedSortNames
     */
    private static function allowedSort(string $sort, array $allowedSortNames): ?string
    {
        $kept = array_filter(
            explode(',', $sort),
            fn (string $part): bool => in_array(mb_ltrim($part, '-'), $allowedSortNames, true),
        );

        return $kept === [] ? null : implode(',', $kept);
    }
}
