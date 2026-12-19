<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\DataTable\DataTable;
use App\Support\DataTable\ListFigure;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * @param  array<string, mixed>  $query
 * @param  list<ListFigure>  $figures
 * @return array<string, array{kind: string, value: float|int|string, of: int|null, of_hint: string|null}>
 */
function userSummary(array $figures, array $query = []): array
{
    app()->instance('request', Request::create('/users', 'GET', $query));

    $summary = DataTable::for(User::query())
        ->globalSearch(['name', 'email'])
        ->summary($figures);

    return collect($summary)->keyBy('key')->map(fn (array $figure): array => [
        'kind' => $figure['kind'],
        'value' => $figure['value'],
        'of' => $figure['of'],
        'of_hint' => $figure['of_hint'],
    ])->all();
}

it('folds counts, a denominator and its hint into one statement', function (): void {
    User::factory()->count(3)->create();
    User::factory()->unverified()->count(2)->create();

    $summary = userSummary([
        ListFigure::count('in_view', 'Users'),
        ListFigure::count('unverified', 'Unverified', 'email_verified_at is null', of: 'status = 1', ofHint: 'ui.list_summary.of'),
    ]);

    expect($summary['in_view'])->toMatchArray(['kind' => 'count', 'value' => 5, 'of' => null])
        ->and($summary['unverified'])->toMatchArray(['value' => 2, 'of' => 5, 'of_hint' => 'ui.list_summary.of']);
});

it('follows the search the table uses', function (): void {
    User::factory()->create(['name' => 'Zed Findable']);
    User::factory()->count(2)->create();

    expect(userSummary([ListFigure::count('in_view', 'Users')], ['filter' => ['search' => 'Findable']])['in_view']['value'])->toBe(1);
});

it('leaves out a figure with no value or no denominator, and everything for an empty view', function (): void {
    User::factory()->count(2)->create();

    $summary = userSummary([
        ListFigure::count('in_view', 'Users'),
        ListFigure::count('none', 'None', of: 'status = 99'),
        ListFigure::oldest('oldest_inactive', 'Oldest inactive', 'created_at', 'status = 99'),
    ]);

    expect(array_keys($summary))->toBe(['in_view'])
        ->and(userSummary([ListFigure::count('in_view', 'Users')], ['filter' => ['search' => 'nobody-matches']]))->toBe([]);
});

it('sends the oldest moment as an ISO string, a sum in decimals and an average to one decimal', function (): void {
    User::factory()->count(3)->create(['status' => 1]);
    User::factory()->create(['status' => 0]);

    $summary = userSummary([
        ListFigure::oldest('oldest', 'Oldest', 'created_at'),
        ListFigure::sum('total', 'Total', 'status', decimals: 2),
        ListFigure::sum('whole', 'Whole', 'status', decimals: 0),
        ListFigure::average('average', 'Average', 'status'),
    ]);

    expect($summary['oldest']['kind'])->toBe('moment')
        ->and($summary['oldest']['value'])->toBeString()->toContain('T')
        ->and($summary['total'])->toMatchArray(['kind' => 'money', 'value' => '0.03'])
        ->and($summary['whole']['value'])->toBe('3')
        ->and($summary['average'])->toMatchArray(['kind' => 'average', 'value' => 0.8, 'of' => 4]);
});

it('leaves the tab out of the column filters when the summary resolves before the rows', function (): void {
    User::factory()->count(2)->create();
    app()->instance('request', Request::create('/users', 'GET', ['tab' => ['status' => '1']]));

    $table = fn (): DataTable => DataTable::for(User::query())->allowedFilters([AllowedFilter::exact('status')]);

    $table()->summary([ListFigure::count('in_view', 'Users')]);

    expect($table()->toArray()['state']['filter'])->toBe([]);
});
