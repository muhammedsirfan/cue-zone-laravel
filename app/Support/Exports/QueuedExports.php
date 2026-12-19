<?php

declare(strict_types=1);

namespace App\Support\Exports;

use App\Contracts\QueuedExport;
use App\Enums\ExportStatus;
use App\Jobs\RunQueuedExport;
use App\Models\DataExport;
use App\Models\User;
use App\Support\Audit\ImpersonationAwareUserResolver;
use App\Support\Audit\SecurityAudit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * Registry of exportable tables, and the one place an export row is created.
 */
final class QueuedExports
{
    /**
     * @return Collection<string, QueuedExport>
     */
    public static function all(): Collection
    {
        return collect((array) config('exports.definitions'))
            ->map(static fn (string $class): QueuedExport => app($class))
            ->keyBy(static fn (QueuedExport $definition): string => $definition->key());
    }

    public static function find(string $key): ?QueuedExport
    {
        return self::all()->get($key);
    }

    /**
     * Whether this user may run, and download, the export: the panel and main-user
     * rules the table's own routes enforce, then the definition's permission.
     */
    public static function permits(QueuedExport $definition, User $user): bool
    {
        return in_array($user->panel(), $definition->panels(), true)
            && (! $definition->mainUserOnly() || $user->isMainUser())
            && $definition->authorize($user);
    }

    /**
     * The filters and sort a table's query string carries, reduced to what the
     * definition allows. A `tab[...]` selection is a filter in disguise (see
     * DataTable), so it is folded in here the same way.
     *
     * @param  array<string, mixed>  $query
     * @param  TableExport<*>  $definition
     * @return array{filter: array<string, mixed>, sort: string|null}
     */
    public static function paramsFromQuery(array $query, TableExport $definition): array
    {
        $allowed = array_map(
            static fn (AllowedFilter|string $filter): string => $filter instanceof AllowedFilter ? $filter->getName() : $filter,
            $definition->filters(),
        );

        $tab = array_filter(
            (array) ($query['tab'] ?? []),
            static fn (string|int $column): bool => in_array($column, $allowed, true),
            ARRAY_FILTER_USE_KEY,
        );

        $sort = $query['sort'] ?? null;

        return [
            'filter' => [...(array) ($query['filter'] ?? []), ...$tab],
            'sort' => is_string($sort) && $sort !== '' ? $sort : null,
        ];
    }

    /**
     * Server-built, from the export's own uuid: nothing from a request reaches it.
     */
    public static function pathFor(DataExport $export): string
    {
        return config('exports.directory').'/'.$export->uuid.'.'.($export->format === 'xlsx' ? 'xlsx' : 'csv');
    }

    /**
     * Queue an export, or return null when the user already has the maximum open.
     *
     * The user row is locked first so two simultaneous requests cannot both read
     * "2 open" and each add a third.
     *
     * @param  array<string, mixed>  $filters
     */
    public function queue(User $user, QueuedExport $definition, string $format, array $filters, ?string $sort): ?DataExport
    {
        // Builds the query without running it: an unknown filter or sort throws
        // here, in the request, instead of failing the job later.
        $definition->query($user, $filters, $sort);

        $export = DB::transaction(function () use ($user, $definition, $format, $filters, $sort): ?DataExport {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            $open = DataExport::query()
                ->where('user_id', $user->getKey())
                ->whereIn('status', [ExportStatus::Queued, ExportStatus::Running])
                ->where('updated_at', '>', now()->subMinutes((int) config('exports.stale_minutes')))
                ->count();

            if ($open >= (int) config('exports.max_open')) {
                return null;
            }

            return DataExport::query()->create([
                'user_id' => $user->getKey(),
                'impersonator_id' => ImpersonationAwareUserResolver::impersonator()?->getKey(),
                'key' => $definition->key(),
                'format' => $format,
                'filters' => ['filter' => $filters, 'sort' => $sort],
                'status' => ExportStatus::Queued,
                'disk' => (string) config('exports.disk'),
            ]);
        });

        if (! $export instanceof DataExport) {
            return null;
        }

        SecurityAudit::record($definition->key().'.export_requested', $user, [
            'format' => $format,
            'filters' => array_keys($filters),
            'sort' => $sort,
            'queued' => true,
        ]);

        dispatch(new RunQueuedExport($export->getKey()));

        return $export;
    }
}
