<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ProjectEntity;
use App\Enums\VendorStatus;
use App\Helpers\GateHelper;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreVendorRequest;
use App\Http\Requests\Admin\UpdateVendorRequest;
use App\Models\Industry;
use App\Models\Offer;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\Vendor;
use App\Support\Billing\Billing;
use App\Support\Billing\BillingPresenter;
use App\Support\DataTable\HasDataTable;
use App\Support\Tenancy\VendorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * Vendor onboarding and account management (SRS FR-SA-2..5). The Super Admin
 * sees a vendor's business details, subscription and counts only — never its
 * customers, devices or tickets.
 */
final class VendorController extends Controller
{
    use HasDataTable;

    public function index(): Response
    {
        GateHelper::read(ProjectEntity::Vendors);

        return Inertia::render('admin/vendors/index', [
            'statuses' => VendorStatus::options(),
            'vendors' => Inertia::defer(fn (): array => $this->dataTable(Vendor::query()->with(['industry', 'subscription.plan'])->withCount('users'))
                ->allowedFilters([AllowedFilter::partial('name'), AllowedFilter::exact('status')])
                ->globalSearch(['name', 'email', 'phone'])
                ->allowedSorts(['name', 'created_at'])
                ->defaultSort('-created_at')
                ->transform(fn (Vendor $vendor): array => [
                    'uuid' => $vendor->uuid,
                    'name' => $vendor->name,
                    'industry' => $vendor->industry?->name,
                    'plan' => $vendor->subscription?->plan->name,
                    'monthly_amount' => $vendor->subscription ? $vendor->subscription->currency.' '.$vendor->subscription->monthly_amount : null,
                    'renews_on' => $vendor->subscription?->renews_on->toDateString(),
                    'status' => $vendor->status->value,
                    'status_label' => $vendor->status->label(),
                    'users_count' => $vendor->users_count,
                ])
                ->toArray()),
        ]);
    }

    public function create(): Response
    {
        GateHelper::create(ProjectEntity::Vendors);

        $today = Date::today();

        return Inertia::render('admin/vendors/add', [
            'industries' => Industry::query()->active()->orderBy('name')->get()->map(fn (Industry $industry): array => ['label' => $industry->name, 'value' => $industry->uuid]),
            'plans' => Plan::query()->active()->orderBy('monthly_price')->get()->map(fn (Plan $plan): array => [
                'label' => "{$plan->name} — {$plan->currency} {$plan->monthly_price}/month".($plan->trial_days > 0 ? " ({$plan->trial_days}-day trial)" : ''),
                'value' => $plan->uuid,
            ]),
            'offers' => Offer::query()->runningOn($today)->with('plan')->get()->map(fn (Offer $offer): array => [
                'label' => "{$offer->name} — {$offer->plan->currency} {$offer->priceFor($offer->plan)}/month",
                'value' => $offer->uuid,
                'plan' => $offer->plan->uuid,
            ]),
            'paymentMethods' => BillingPresenter::manualMethods(),
            'today' => $today->toDateString(),
        ]);
    }

    public function store(StoreVendorRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $vendor = Billing::onboard([
            ...$data,
            'industry_id' => $data['industry_id'] ? Industry::query()->where('uuid', $data['industry_id'])->value('id') : null,
            'plan_id' => (int) Plan::query()->where('uuid', $data['plan_id'])->value('id'),
            'offer_id' => $data['offer_id'] ? (int) Offer::query()->where('uuid', $data['offer_id'])->value('id') : null,
            'contact_name' => $data['contact_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'first_payment' => (bool) ($data['first_payment'] ?? false),
            'payment_method' => $data['payment_method'] ?? null,
            'payment_reference' => $data['payment_reference'] ?? null,
        ], $request->user());

        Toast::success('Vendor created. Use Admin invitation to set up the first login.');

        return to_route('admin.vendors.show', $vendor);
    }

    public function show(Vendor $vendor): Response
    {
        GateHelper::read(ProjectEntity::Vendors);
        Gate::authorize('view', $vendor);

        $vendor->load(['industry', 'subscription.plan', 'subscription.offer'])->loadCount('users');
        $subscription = $vendor->subscription;

        return Inertia::render('admin/vendors/show', [
            'inviteUrl' => request()->user()->hasRole('admin') && \Illuminate\Support\Facades\DB::table('vendor_invitations')
                ->where('vendor_id', $vendor->id)->whereNull('accepted_at')->exists() ? route('admin.invite', $vendor) : null,
            'vendor' => [
                'uuid' => $vendor->uuid,
                'name' => $vendor->name,
                'industry' => $vendor->industry?->name,
                'industry_id' => $vendor->industry?->uuid,
                'contact_name' => $vendor->contact_name,
                'email' => $vendor->email,
                'phone' => $vendor->phone,
                'address' => $vendor->address,
                'country_code' => $vendor->country_code,
                'currency' => $vendor->currency,
                'timezone' => $vendor->timezone,
                'status' => $vendor->status->value,
                'status_label' => $vendor->status->label(),
                'suspended_reason' => $vendor->suspended_reason,
                'users_count' => $vendor->users_count,
                'created_at' => $vendor->created_at?->toDateString(),
            ],
            'subscription' => $subscription ? BillingPresenter::subscription($subscription) : null,
            'usage' => app(VendorContext::class)->run($vendor, fn (): array => BillingPresenter::usage()),
            'payments' => $vendor->payments()->with('recorder')->latest('paid_on')->latest('id')->get()
                ->map(fn (SubscriptionPayment $payment): array => BillingPresenter::payment($payment)),
            'industries' => Industry::query()->orderBy('name')->get()->map(fn (Industry $industry): array => ['label' => $industry->name, 'value' => $industry->uuid]),
            'paymentMethods' => BillingPresenter::manualMethods(),
            'today' => Date::today()->toDateString(),
        ]);
    }

    public function update(UpdateVendorRequest $request, Vendor $vendor): RedirectResponse
    {
        Gate::authorize('update', $vendor);

        $data = $request->validated();

        $vendor->update([
            'name' => $data['name'],
            'industry_id' => $data['industry_id'] ? Industry::query()->where('uuid', $data['industry_id'])->value('id') : null,
            'contact_name' => $data['contact_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'country_code' => $data['country_code'],
            'currency' => $data['currency'],
            'timezone' => $data['timezone'],
        ]);
        $vendor->subscription?->update(['grace_days' => $data['grace_days']]);

        Billing::refresh($vendor->refresh(), Date::today(), notify: false);

        Toast::success('Vendor updated.');

        return to_route('admin.vendors.show', $vendor);
    }

    public function suspend(Vendor $vendor): RedirectResponse
    {
        GateHelper::update(ProjectEntity::Vendors);
        Gate::authorize('update', $vendor);

        Billing::suspend($vendor);

        Toast::success('Vendor suspended. Their users can no longer sign in.');

        return back();
    }

    public function reactivate(Vendor $vendor): RedirectResponse
    {
        GateHelper::update(ProjectEntity::Vendors);
        Gate::authorize('update', $vendor);

        Billing::reactivate($vendor->load('subscription'));

        Toast::success("Vendor reactivated. Status is now {$vendor->refresh()->status->label()}.");

        return back();
    }

    public function receipt(Vendor $vendor, SubscriptionPayment $payment): Response
    {
        GateHelper::read(ProjectEntity::Vendors);
        Gate::authorize('view', $vendor);
        abort_unless($payment->vendor_id === $vendor->id, 404);

        return Inertia::render('billing/receipt', BillingPresenter::receipt($payment->load(['vendor', 'subscription.plan', 'recorder'])));
    }
}
