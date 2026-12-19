<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\FoundationEntity;
use App\Helpers\GateHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\DataTable\DataTable;
use App\Support\DataTable\HasDataTable;
use App\Support\Exports\Definitions\AuditsExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use OwenIt\Auditing\Models\Audit;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The audit log — every recorded change in one reviewable place.
 *
 * Read-only by design: the trail is append-only, so `FoundationEntity::Audits` only
 * exposes a read action and there is no create/update/delete path. `read.audits`
 * is not delegatable, so it never appears in a sub-role's permission matrix.
 */
final class AuditController extends Controller
{
    use HasDataTable;

    public function index(Request $request, AuditsExport $definition)
    {
        GateHelper::read(FoundationEntity::Audits);

        return Inertia::render('admin/audits/index', [
            'audits' => Inertia::defer(fn (): array => $this->auditsTable($definition, $request->user())->toArray()),
            // Two DISTINCT scans of the largest table in the schema, for a value
            // set that changes only when a new model becomes auditable. Cached
            // for an hour rather than recomputed on every page load.
            'filterOptions' => Inertia::defer(fn (): array => Cache::remember(
                'audits.filter-options',
                now()->addHour(),
                static fn (): array => [
                    'events' => Audit::query()->distinct()->orderBy('event')->pluck('event')->all(),
                    'types' => Audit::query()->distinct()->orderBy('auditable_type')->pluck('auditable_type')
                        ->map(static fn (?string $type): string => class_basename((string) $type))
                        ->unique()->values()->all(),
                ],
            ), 'filterOptions'),
        ]);
    }

    public function export(Request $request, AuditsExport $definition): BinaryFileResponse|StreamedResponse|RedirectResponse
    {
        GateHelper::read(FoundationEntity::Audits);

        return $this->exportResponse($request, $definition, $this->auditsTable($definition, $request->user()), 'audits');
    }

    private function auditsTable(AuditsExport $definition, User $actor): DataTable
    {
        return $this->dataTable($definition->base($actor))
            ->allowedFilters($definition->filters())
            ->allowedSorts($definition->sorts())
            ->defaultSort($definition->defaultSort())
            ->transform(fn (Audit $audit): array => [
                ...$definition->row($audit),
                'id' => $audit->id,
                'created_at' => $audit->created_at?->toIso8601String(),
            ]);
    }
}
