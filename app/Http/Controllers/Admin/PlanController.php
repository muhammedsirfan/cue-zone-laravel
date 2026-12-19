<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\PlanFeature;
use App\Enums\ProjectEntity;
use App\Helpers\GateHelper;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlanRequest;
use App\Models\Plan;
use App\Support\DataTable\HasDataTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;

final class PlanController extends Controller
{
    use HasDataTable;

    public function index(): Response
    {
        GateHelper::read(ProjectEntity::Plans);

        return Inertia::render('admin/plans/index', [
            'features' => PlanFeature::options(),
            'plans' => Inertia::defer(fn (): array => $this->dataTable(Plan::query()->withCount('subscriptions'))
                ->allowedFilters([AllowedFilter::partial('name'), AllowedFilter::exact('status')])
                ->globalSearch(['name'])
                ->allowedSorts(['name', 'monthly_price', 'created_at'])
                ->defaultSort('monthly_price')
                ->transform(fn (Plan $plan): array => [
                    'uuid' => $plan->uuid,
                    'name' => $plan->name,
                    'description' => $plan->description,
                    'monthly_price' => (string) $plan->monthly_price,
                    'currency' => $plan->currency,
                    'max_users' => $plan->max_users,
                    'max_roles' => $plan->max_roles,
                    'trial_days' => $plan->trial_days,
                    'features' => $plan->features ?? [],
                    'status' => $plan->status,
                    'subscriptions_count' => $plan->subscriptions_count,
                ])
                ->toArray()),
        ]);
    }

    public function store(PlanRequest $request): RedirectResponse
    {
        Plan::query()->create($request->validated());

        Toast::success('Plan created.');

        return to_route('admin.plans.index');
    }

    public function update(PlanRequest $request, Plan $plan): RedirectResponse
    {
        // Vendors already on the plan keep the charge agreed at onboarding.
        $plan->update($request->validated());

        Toast::success('Plan updated. Existing vendors keep their agreed monthly charge.');

        return to_route('admin.plans.index');
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        GateHelper::delete(ProjectEntity::Plans);
        Gate::authorize('delete', $plan);

        if ($plan->subscriptions()->exists()) {
            Toast::error('This plan has vendors on it. Mark it inactive instead.');

            return back();
        }

        $plan->delete();

        Toast::success('Plan deleted.');

        return to_route('admin.plans.index');
    }
}
