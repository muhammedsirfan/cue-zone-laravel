<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ProjectEntity;
use App\Helpers\GateHelper;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndustryRequest;
use App\Models\Industry;
use App\Support\DataTable\HasDataTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;

final class IndustryController extends Controller
{
    use HasDataTable;

    public function index(): Response
    {
        GateHelper::read(ProjectEntity::Industries);

        return Inertia::render('admin/industries/index', [
            'industries' => Inertia::defer(fn (): array => $this->dataTable(Industry::query()->withCount('vendors'))
                ->allowedFilters([AllowedFilter::partial('name'), AllowedFilter::exact('status')])
                ->globalSearch(['name'])
                ->allowedSorts(['name', 'created_at'])
                ->defaultSort('name')
                ->transform(fn (Industry $industry): array => [
                    'uuid' => $industry->uuid,
                    'name' => $industry->name,
                    'description' => $industry->description,
                    'status' => $industry->status,
                    'vendors_count' => $industry->vendors_count,
                ])
                ->toArray()),
        ]);
    }

    public function store(IndustryRequest $request): RedirectResponse
    {
        Industry::query()->create($request->validated());

        Toast::success('Industry created.');

        return to_route('admin.industries.index');
    }

    public function update(IndustryRequest $request, Industry $industry): RedirectResponse
    {
        $industry->update($request->validated());

        Toast::success('Industry updated.');

        return to_route('admin.industries.index');
    }

    public function destroy(Industry $industry): RedirectResponse
    {
        GateHelper::delete(ProjectEntity::Industries);
        Gate::authorize('delete', $industry);

        $industry->delete();

        Toast::success('Industry deleted.');

        return to_route('admin.industries.index');
    }
}
