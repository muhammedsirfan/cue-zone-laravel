<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Models\Audit;

beforeEach(function (): void {
    actingAsAdmin();
});

/**
 * @param  array<string, mixed>  $query
 * @return array{rows: array<int, mixed>, meta: array<string, mixed>, state: array<string, mixed>}
 */
function edgeCaseUsersTable(array $query = []): array
{
    $version = app(HandleInertiaRequests::class)->version(request());

    return test()->get(route('admin.users.index', $query), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $version,
        'X-Inertia-Partial-Component' => 'shared/users/index',
        'X-Inertia-Partial-Data' => 'users',
    ])->assertOk()->json('props.users');
}

function auditedCsvExportQueryCount(int $rows): int
{
    $causer = User::factory()->create();

    foreach (User::factory()->count($rows)->create() as $user) {
        Audit::query()->create([
            'user_type' => $causer->getMorphClass(),
            'user_id' => $causer->id,
            'event' => 'updated',
            'auditable_type' => $user->getMorphClass(),
            'auditable_id' => $user->id,
            'old_values' => [],
            'new_values' => ['name' => $user->name],
        ]);
    }

    $response = test()->get(route('admin.audits.export', ['format' => 'csv']))->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $response->streamedContent();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('searches a term containing a comma', function (): void {
    User::factory()->create(['name' => 'Smith, John']);

    $rows = collect(edgeCaseUsersTable(['filter' => ['search' => 'Smith, John']])['rows']);

    expect($rows->pluck('name')->all())->toBe(['Smith, John']);
});

it('matches LIKE wildcards literally', function (): void {
    User::factory()->create(['name' => 'Fifty % Off']);

    $rows = collect(edgeCaseUsersTable(['filter' => ['search' => '%']])['rows']);

    expect($rows->pluck('name')->all())->toBe(['Fifty % Off']);
});

it('serves the last page when the requested page is past the end', function (): void {
    User::factory()->count(3)->create();

    $table = edgeCaseUsersTable(['page' => 99]);

    expect($table['meta']['currentPage'])->toBe($table['meta']['lastPage'])
        ->and($table['rows'])->not->toBeEmpty();
});

it('eager loads relations while exporting', function (): void {
    expect(auditedCsvExportQueryCount(20))->toBe(auditedCsvExportQueryCount(3));
});
