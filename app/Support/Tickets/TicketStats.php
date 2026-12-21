<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\AccessScope;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Models\ServiceType;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Tenancy\VendorAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ticket counts and revenue for one shop, aggregated in SQL. Days are the
 * shop's own days, not UTC ones. Revenue is the final amount of delivered
 * tickets, counted on the day they were delivered.
 */
final readonly class TicketStats
{
    public function __construct(private Vendor $vendor, private ?User $viewer = null) {}

    /**
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        $today = CarbonImmutable::now($this->vendor->timezone)->startOfDay();
        $open = fn (): Builder => $this->tickets()->whereNull('closed_at');

        $byStatus = $open()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $overdue = fn (): Builder => $open()->whereNotNull('expected_delivery_on')->where('expected_delivery_on', '<', $today->toDateString());

        return [
            'queue' => $this->queue($today),
            'open' => (int) $byStatus->sum(),
            'overdue' => $overdue()->count(),
            'ready' => (int) ($byStatus[TicketStatus::Handover->value] ?? 0),
            'receivedToday' => $this->tickets()->where('created_at', '>=', $today->utc())->count(),
            'byStatus' => collect(TicketStatus::cases())
                ->reject(fn (TicketStatus $status): bool => $status === TicketStatus::Cancelled)
                ->map(fn (TicketStatus $status): array => ['status' => $status->value, 'label' => $status->label(), 'value' => (int) ($byStatus[$status->value] ?? 0)])
                ->values()->all(),
            'overdueTickets' => $overdue()->with(['customer', 'assignee'])->oldest('expected_delivery_on')->limit(10)->get()
                ->map(fn (Ticket $ticket): array => [
                    'uuid' => $ticket->uuid,
                    'number' => $ticket->number,
                    'customer' => $ticket->customer->name,
                    'item' => $ticket->item_summary,
                    'status' => $ticket->status->value,
                    'status_label' => $ticket->status->label(),
                    'assignee' => $ticket->assignee?->name,
                    'expected_delivery_on' => $ticket->expected_delivery_on?->toDateString(),
                ])->all(),
            // Only someone who sees every ticket sees how they are spread across staff.
            'workload' => $this->seesAll() ? $this->workload($open()) : null,
        ];
    }

    /**
     * @return array{totals: array<string, mixed>, series: list<array<string, mixed>>, technicians: list<array<string, mixed>>, serviceTypes: list<array<string, mixed>>}
     */
    public function report(CarbonImmutable $from, CarbonImmutable $to, string $group): array
    {
        [$start, $end] = [$from->shiftTimezone($this->vendor->timezone)->startOfDay()->utc(), $to->shiftTimezone($this->vendor->timezone)->endOfDay()->utc()];
        $received = fn (): Builder => $this->tickets()->whereBetween('created_at', [$start, $end]);
        $delivered = fn (): Builder => $this->tickets()->where('status', TicketStatus::Handover->value)->whereBetween('closed_at', [$start, $end]);
        $format = $group === 'month' ? '%Y-%m' : '%Y-%m-%d';
        $offset = CarbonImmutable::now($this->vendor->timezone)->format('P');
        $bucket = fn (string $column): string => "DATE_FORMAT(CONVERT_TZ({$column}, '+00:00', '{$offset}'), '{$format}')";

        $receivedBy = $received()->toBase()->selectRaw($bucket('created_at').' as period, count(*) as total')->groupBy('period')->pluck('total', 'period');
        $deliveredBy = $delivered()->toBase()->selectRaw($bucket('closed_at').' as period, count(*) as total, coalesce(sum(final_amount), 0) as revenue')->groupBy('period')->get()->keyBy('period');

        $series = [];
        for ($cursor = $from->startOfDay(); $cursor <= $to; $cursor = $group === 'month' ? $cursor->addMonthNoOverflow()->startOfMonth() : $cursor->addDay()) {
            $key = $cursor->format($group === 'month' ? 'Y-m' : 'Y-m-d');
            $series[$key] = [
                'period' => $key,
                'received' => (int) ($receivedBy[$key] ?? 0),
                'delivered' => (int) ($deliveredBy[$key]->total ?? 0),
                'revenue' => $this->money($deliveredBy[$key]->revenue ?? 0),
            ];
        }

        $turnaround = $delivered()->toBase()->selectRaw('avg(timestampdiff(hour, created_at, closed_at)) as hours')->value('hours');

        return [
            'totals' => [
                'received' => (int) $receivedBy->sum(),
                'delivered' => (int) $deliveredBy->sum('total'),
                'cancelled' => $this->tickets()->where('status', TicketStatus::Cancelled->value)->whereBetween('closed_at', [$start, $end])->count(),
                'revenue' => $this->money($deliveredBy->sum('revenue')),
                'turnaroundDays' => $turnaround === null ? null : round((float) $turnaround / 24, 1),
                'currency' => $this->vendor->currency,
            ],
            'voiceSeconds' => (int) \App\Models\CallSession::query()->whereBetween('created_at', [$start, $end])->sum('duration_seconds'),
            'series' => array_values($series),
            'technicians' => $this->breakdown($received, $delivered, 'assigned_to', fn (array $ids): array => User::query()->whereIn('id', $ids)->pluck('name', 'id')->all(), 'Unassigned'),
            'serviceTypes' => $this->breakdown($received, $delivered, 'service_type_id', fn (array $ids): array => ServiceType::query()->whereIn('id', $ids)->pluck('name', 'id')->all(), '—'),
        ];
    }

    private function queue(CarbonImmutable $today): array
    {
        $user = $this->viewer;
        $title = match (true) {
            ! $user || VendorAccess::isVendorAdmin($user) => 'Business health',
            VendorAccess::scope($user, VendorPermission::TicketsView) === AccessScope::Assigned => 'My jobs',
            VendorAccess::allows($user, VendorPermission::TicketsCreate) => 'Front desk',
            default => 'Shop floor',
        };
        $jobs = $this->tickets()->whereNull('closed_at');
        if ($title === 'Front desk') {
            $jobs->whereIn('status', ['intake', 'approval', 'handover']);
        } elseif ($title === 'Shop floor') {
            $jobs->whereIn('status', ['inspection', 'estimate', 'repair', 'testing']);
        }

        return [
            'title' => $title,
            'jobs' => $jobs->orderByRaw('expected_delivery_on IS NULL')->orderBy('expected_delivery_on')
                ->oldest('created_at')->limit(8)->get()->map(fn (Ticket $ticket) => [
                    'uuid' => $ticket->uuid,
                    'number' => $ticket->number,
                    'status' => $ticket->status->label(),
                    'held' => $ticket->on_hold,
                    'days' => (int) $ticket->created_at->copy()->setTimezone($this->vendor->timezone)->startOfDay()->diffInDays($today),
                ])->all(),
        ];
    }

    private function money(mixed $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }

    private function seesAll(): bool
    {
        return ! $this->viewer instanceof User || VendorAccess::scope($this->viewer, VendorPermission::TicketsView) === AccessScope::All;
    }

    /**
     * @return Builder<Ticket>
     */
    private function tickets(): Builder
    {
        $query = Ticket::query();

        return $this->viewer instanceof User ? VendorAccess::visibleTickets($query, $this->viewer) : $query;
    }

    /**
     * Open tickets per assignee, busiest first.
     *
     * @param  Builder<Ticket>  $open
     * @return list<array{name: string, open: int}>
     */
    private function workload(Builder $open): array
    {
        $counts = $open->toBase()->selectRaw('assigned_to, count(*) as total')->groupBy('assigned_to')->pluck('total', 'assigned_to');
        $names = User::query()->whereIn('id', $counts->keys()->filter())->pluck('name', 'id');

        return $counts->map(fn ($total, $id): array => ['name' => $names[$id] ?? 'Unassigned', 'open' => (int) $total])
            ->sortByDesc('open')->values()->all();
    }

    /**
     * @param  callable(): Builder<Ticket>  $received
     * @param  callable(): Builder<Ticket>  $delivered
     * @param  callable(list<int>): array<int, string>  $names
     * @return list<array{name: string, received: int, delivered: int, revenue: string}>
     */
    private function breakdown(callable $received, callable $delivered, string $column, callable $names, string $fallback): array
    {
        $in = $received()->toBase()->selectRaw("{$column} as k, count(*) as total")->groupBy('k')->pluck('total', 'k');
        $out = $delivered()->toBase()->selectRaw("{$column} as k, count(*) as total, coalesce(sum(final_amount), 0) as revenue")->groupBy('k')->get()->keyBy('k');
        $keys = $in->keys()->merge($out->keys())->unique();
        $labels = $names($keys->filter()->map(fn ($key): int => (int) $key)->values()->all());

        return $keys->map(fn ($key): array => [
            'name' => $labels[$key] ?? $fallback,
            'received' => (int) ($in[$key] ?? 0),
            'delivered' => (int) ($out[$key]->total ?? 0),
            'revenue' => $this->money($out[$key]->revenue ?? 0),
        ])->sortByDesc('received')->values()->all();
    }
}
