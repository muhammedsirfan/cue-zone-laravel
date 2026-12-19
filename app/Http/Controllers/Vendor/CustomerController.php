<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\VendorPermission;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\VendorCustomer;
use App\Support\DataTable\HasDataTable;
use App\Support\Tenancy\VendorAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;

/** Customers and their tickets. */
final class CustomerController extends Controller
{
    use HasDataTable;

    public function index(Request $request): Response
    {
        VendorAccess::authorize($request->user(), VendorPermission::Customers);

        return Inertia::render('vendor/customers/index', [
            'customers' => Inertia::defer(fn (): array => $this->dataTable(VendorCustomer::query()->withCount([
                'tickets',
                'tickets as open_tickets_count' => fn ($query) => $query->whereNull('closed_at'),
            ]))
                ->allowedFilters([AllowedFilter::partial('name'), AllowedFilter::partial('phone')])
                ->globalSearch(['name', 'phone', 'email'])
                ->allowedSorts(['name', 'created_at'])
                ->defaultSort('-created_at')
                ->transform(fn (VendorCustomer $customer): array => [
                    'uuid' => $customer->uuid,
                    'name' => $customer->name,
                    'phone' => $customer->phone,
                    'email' => $customer->email,
                    'open_tickets_count' => $customer->getAttribute('open_tickets_count'),
                    'tickets_count' => $customer->tickets_count,
                ])
                ->toArray()),
        ]);
    }

    public function show(Request $request, VendorCustomer $customer): Response
    {
        $user = $request->user();
        VendorAccess::authorize($user, VendorPermission::Customers);

        $tickets = VendorAccess::visibleTickets($customer->tickets()->getQuery(), $user)->with('assignee')->latest('id')->get();

        return Inertia::render('vendor/customers/show', [
            'customer' => [
                ...$customer->only(['uuid', 'name', 'phone', 'email', 'preferred_language', 'recording_consent', 'notes']),
                'recording_consent_at' => $customer->recording_consent_at?->toIso8601String(),
            ],
            'tickets' => $tickets->map(fn (Ticket $ticket): array => [
                'uuid' => $ticket->uuid,
                'number' => $ticket->number,
                'status' => $ticket->status->value,
                'status_label' => $ticket->status->label(),
                'item' => $ticket->item_summary,
                'problem' => $ticket->problem,
                'final_amount' => $ticket->final_amount,
                'assignee' => $ticket->assignee?->name,
                'created_at' => $ticket->created_at?->toIso8601String(),
                'closed_at' => $ticket->closed_at?->toIso8601String(),
            ]),
            'languages' => TicketController::languages(),
            'canCreate' => VendorAccess::allows($user, VendorPermission::TicketsCreate),
        ]);
    }

    public function update(Request $request, VendorCustomer $customer): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::Customers);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:6', 'max:32'],
            'email' => ['nullable', 'email', 'max:254'],
            'preferred_language' => ['required', Rule::in(['en', 'ar', 'hi'])],
            'recording_consent' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $phone = VendorCustomer::normalisePhone($data['phone']);
        if (VendorCustomer::query()->where('phone', $phone)->whereKeyNot($customer->id)->exists()) {
            return back()->withErrors(['phone' => 'Another customer already has this phone number.']);
        }

        $consent = (bool) ($data['recording_consent'] ?? false);
        $customer->update([
            ...$data,
            'phone' => $phone,
            'recording_consent' => $consent,
            'recording_consent_at' => $consent ? ($customer->recording_consent_at ?? now()) : null,
        ]);

        Toast::success('Customer saved.');

        return back();
    }

    /** Intake lookup: who is this phone number, and what did they bring in lately? */
    public function lookup(Request $request): JsonResponse
    {
        abort_unless(VendorAccess::allows($request->user(), VendorPermission::TicketsCreate), 403);

        $phone = VendorCustomer::normalisePhone((string) $request->query('phone', ''));
        $customer = mb_strlen($phone) >= 6 ? VendorCustomer::query()->where('phone', $phone)->first() : null;

        if (! $customer instanceof VendorCustomer) {
            return response()->json(['customer' => null]);
        }

        $recent = VendorAccess::visibleTickets($customer->tickets()->getQuery(), $request->user())->latest('id')->limit(5)->get();

        return response()->json([
            'customer' => [
                'uuid' => $customer->uuid,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'preferred_language' => $customer->preferred_language,
                'recording_consent' => $customer->recording_consent,
                'recent' => $recent->map(fn (Ticket $ticket): array => [
                    'uuid' => $ticket->uuid,
                    'number' => $ticket->number,
                    'item' => $ticket->item_summary,
                    'status_label' => $ticket->status->label(),
                    'open' => $ticket->isOpen(),
                ]),
            ],
        ]);
    }
}
