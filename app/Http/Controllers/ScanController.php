<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\VendorPermission;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\TicketLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A scanned label (/s/…). Staff only: a signed-out visitor signs in and comes
 * back here. Staff of the ticket's shop who may see it go to the ticket;
 * everyone else learns only that it is not theirs to open.
 */
final class ScanController extends Controller
{
    public function show(Request $request, string $token, VendorContext $context): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            if (preg_match('/^'.TicketLinks::PATTERN.'$/', $token) === 1) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return to_route('login');
        }

        $ticket = TicketLinks::resolve($token, TicketLinks::SCAN);

        if ($ticket instanceof Ticket && $user->vendor_id === $ticket->vendor_id
            && $context->run($ticket->vendor, fn (): bool => VendorAccess::allows($user, VendorPermission::TicketsView, $ticket))) {
            return to_route('vendor.tickets.show', $ticket);
        }

        return Inertia::render('public/scan-not-here');
    }
}
