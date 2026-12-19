<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\AccessScope;
use App\Enums\VendorPermission;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Models\CallbackRequest;
use App\Models\Ticket;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tickets\TicketWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Customers waiting for a call back (SRS FR-AI-7), and marking each one done. */
final class CallbackController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if(VendorAccess::scope($user, VendorPermission::TicketsView) === AccessScope::None, 403);

        $query = CallbackRequest::query()
            ->with(['ticket.customer', 'ticket.device', 'handler'])
            ->whereHas('ticket', fn (Builder $tickets): Builder => VendorAccess::visibleTickets($tickets, $user));

        $present = fn (CallbackRequest $callback): array => [
            'uuid' => $callback->uuid,
            'note' => $callback->note,
            'source' => $callback->source,
            'at' => $callback->created_at?->toIso8601String(),
            'handled_at' => $callback->handled_at?->toIso8601String(),
            'handled_by' => $callback->handler?->name,
            'ticket' => [
                'uuid' => $callback->ticket->uuid,
                'number' => $callback->ticket->number,
                'status_label' => $callback->ticket->status->label(),
                'device' => $callback->ticket->device->label,
                'customer' => $callback->ticket->customer->name,
                'phone' => $callback->ticket->customer->phone,
            ],
            'can_handle' => VendorAccess::allows($user, VendorPermission::TicketsUpdate, $callback->ticket),
        ];

        return Inertia::render('vendor/callbacks/index', [
            'open' => (clone $query)->open()->oldest('id')->get()->map($present)->values(),
            'recent' => (clone $query)->whereNotNull('handled_at')->latest('handled_at')->limit(20)->get()->map($present)->values(),
        ]);
    }

    public function done(Request $request, CallbackRequest $callback): RedirectResponse
    {
        $callback->loadMissing('ticket');
        abort_unless($callback->ticket instanceof Ticket, 404);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        TicketWorkflow::handleCallback($callback, $request->user(), $data['note'] ?? null);

        Toast::success("Call back for {$callback->ticket->number} marked done.");

        return back();
    }
}
