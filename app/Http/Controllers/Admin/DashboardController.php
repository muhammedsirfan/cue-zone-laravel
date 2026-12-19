<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\FoundationEntity;
use App\Enums\TicketStatus;
use App\Enums\VendorStatus;
use App\Helpers\GateHelper;
use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Tenancy\VendorContext;
use App\Support\ViewerTimezone;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Super Admin dashboard: vendor counts and subscription revenue only — never
 * a vendor's customers, devices or tickets.
 */
final class DashboardController extends Controller
{
    /**
     * The dashboard shell renders immediately; the counts and the trend series
     * stream in behind it. They sit in separate defer groups so Inertia fetches
     * them as two parallel requests — the cheap counts land well before the
     * aggregation, instead of both waiting on the slower one.
     */
    public function index(): Response
    {
        GateHelper::access(FoundationEntity::Dashboard);

        return Inertia::render('admin/dashboard/index', [
            'stats' => Inertia::defer(fn (): array => $this->billingStats(), 'stats'),
            'usersTrend' => Inertia::defer(fn (): array => $this->usersTrend(), 'charts'),
            'ticketsByVendor' => Inertia::defer(fn (): array => $this->ticketsByVendor(), 'stats'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function billingStats(): array
    {
        $byStatus = Vendor::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $today = CarbonImmutable::today();

        $sumBy = fn ($query): array => $query->toBase()->selectRaw('currency, sum(amount) as total')->groupBy('currency')->pluck('total', 'currency')
            ->map(fn ($total, $currency): string => $currency.' '.number_format((float) $total, 2))->values()->all();
        $dueBy = fn (array $statuses): array => Subscription::query()->whereHas('vendor', fn (\Illuminate\Contracts\Database\Query\Builder $vendor) => $vendor->whereIn('status', $statuses))
            ->toBase()->selectRaw('currency, sum(monthly_amount) as total')->groupBy('currency')->pluck('total', 'currency')
            ->map(fn ($total, $currency): string => $currency.' '.number_format((float) $total, 2))->values()->all();

        return [
            'vendors' => (int) $byStatus->sum(),
            'byStatus' => collect(VendorStatus::cases())->map(fn (VendorStatus $status): array => [
                'status' => $status->value,
                'label' => $status->label(),
                'value' => (int) ($byStatus[$status->value] ?? 0),
            ])->all(),
            'collectedThisMonth' => $sumBy(SubscriptionPayment::query()->whereBetween('paid_on', [$today->startOfMonth(), $today->endOfMonth()])),
            'paymentsThisMonth' => SubscriptionPayment::query()->whereBetween('paid_on', [$today->startOfMonth(), $today->endOfMonth()])->count(),
            'dueSoon' => $dueBy([VendorStatus::DueSoon->value]),
            'overdue' => $dueBy([VendorStatus::Overdue->value, VendorStatus::Suspended->value]),
        ];
    }

    /**
     * Ticket counts per vendor — counts only, as agreed: the platform never reads
     * a vendor's tickets, customers or devices.
     *
     * @return list<array{vendor: string, uuid: string, total: int, open: int, thisMonth: int}>
     */
    private function ticketsByVendor(): array
    {
        $monthStart = CarbonImmutable::now()->startOfMonth();
        $open = implode(',', array_map(fn (string $status): string => "'{$status}'", TicketStatus::openValues()));

        $counts = app(VendorContext::class)->asPlatform(fn () => Ticket::query()->toBase()
            ->selectRaw("vendor_id, count(*) as total, sum(case when status in ({$open}) then 1 else 0 end) as open_count, sum(case when created_at >= ? then 1 else 0 end) as month_count", [$monthStart])
            ->groupBy('vendor_id')
            ->get()
            ->keyBy('vendor_id'));

        return Vendor::query()->orderBy('name')->get(['id', 'uuid', 'name'])
            ->map(fn (Vendor $vendor): array => [
                'vendor' => $vendor->name,
                'uuid' => $vendor->uuid,
                'total' => (int) ($counts[$vendor->id]->total ?? 0),
                'open' => (int) ($counts[$vendor->id]->open_count ?? 0),
                'thisMonth' => (int) ($counts[$vendor->id]->month_count ?? 0),
            ])
            ->sortByDesc('total')->values()->all();
    }

    /**
     * New users per day for the last 7 days, in the viewer's own days rather
     * than UTC ones — otherwise a +05:30 reader sees the first 5.5 hours of each
     * of their days counted against the previous bar.
     *
     * @return array<int, array{label: string, value: int}>
     */
    private function usersTrend(): array
    {
        $zone = ViewerTimezone::zone();
        $offset = ViewerTimezone::offset();
        $today = CarbonImmutable::now($zone)->startOfDay();

        // Aggregated in SQL rather than hydrating a model per row and grouping
        // in PHP; only seven rows ever come back. The lower bound stays a plain
        // UTC comparison so the `created_at` index is still used — only the
        // grouping key is shifted into the viewer's zone.
        $counts = User::query()
            ->where('created_at', '>=', $today->subDays(6)->utc())
            ->selectRaw("DATE(CONVERT_TZ(created_at, '+00:00', ?)) as day, COUNT(*) as total", [$offset])
            ->groupBy('day')
            ->pluck('total', 'day');

        return collect(range(6, 0))
            ->map(function (int $daysAgo) use ($counts, $today): array {
                $date = $today->subDays($daysAgo);

                return [
                    'label' => $date->format('D'),
                    'value' => (int) ($counts[$date->toDateString()] ?? 0),
                ];
            })
            ->all();
    }
}
