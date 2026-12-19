<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\DiscountType;
use App\Enums\ProjectEntity;
use App\Helpers\GateHelper;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OfferRequest;
use App\Models\Offer;
use App\Models\Plan;
use App\Support\DataTable\HasDataTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;

final class OfferController extends Controller
{
    use HasDataTable;

    public function index(): Response
    {
        GateHelper::read(ProjectEntity::Offers);

        return Inertia::render('admin/offers/index', [
            'plans' => Plan::query()->orderBy('name')->get()->map(fn (Plan $plan): array => [
                'label' => "{$plan->name} ({$plan->currency} {$plan->monthly_price})",
                'value' => $plan->uuid,
            ]),
            'discountTypes' => array_map(fn (DiscountType $type): array => ['label' => $type->label(), 'value' => $type->value], DiscountType::cases()),
            'offers' => Inertia::defer(fn (): array => $this->dataTable(Offer::query()->with('plan'))
                ->allowedFilters([AllowedFilter::partial('name'), AllowedFilter::exact('status')])
                ->globalSearch(['name'])
                ->allowedSorts(['name', 'starts_on', 'ends_on'])
                ->defaultSort('-starts_on')
                ->transform(fn (Offer $offer): array => [
                    'uuid' => $offer->uuid,
                    'name' => $offer->name,
                    'plan_id' => $offer->plan->uuid,
                    'plan_name' => $offer->plan->name,
                    'discount_type' => $offer->discount_type->value,
                    'value' => (string) $offer->value,
                    'offer_price' => $offer->plan->currency.' '.$offer->priceFor($offer->plan),
                    'starts_on' => $offer->starts_on->toDateString(),
                    'ends_on' => $offer->ends_on->toDateString(),
                    'status' => $offer->status,
                ])
                ->toArray()),
        ]);
    }

    public function store(OfferRequest $request): RedirectResponse
    {
        Offer::query()->create($this->attributes($request));

        Toast::success('Offer created.');

        return to_route('admin.offers.index');
    }

    public function update(OfferRequest $request, Offer $offer): RedirectResponse
    {
        $offer->update($this->attributes($request));

        Toast::success('Offer updated.');

        return to_route('admin.offers.index');
    }

    public function destroy(Offer $offer): RedirectResponse
    {
        GateHelper::delete(ProjectEntity::Offers);
        Gate::authorize('delete', $offer);

        $offer->delete();

        Toast::success('Offer deleted.');

        return to_route('admin.offers.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(OfferRequest $request): array
    {
        return [
            ...$request->safe()->except('plan_id'),
            'plan_id' => Plan::query()->where('uuid', $request->validated('plan_id'))->value('id'),
        ];
    }
}
