<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\VendorPermission;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\VendorSetting;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\TicketLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class TicketMessageController
{
    public function customer(Request $request, string $token, VendorContext $context): View|RedirectResponse
    {
        $ticket = TicketLinks::resolve($token, TicketLinks::TRACK);
        abort_unless($ticket?->vendor?->status->allowsSignIn(), 404);

        return $context->run($ticket->vendor, fn () => $this->thread($request, $ticket, $token));
    }

    public function staff(Request $request, Ticket $ticket): View|RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        if ($request->isMethod('post')) {
            VendorAccess::authorize($request->user(), VendorPermission::TicketsUpdate, $ticket);
        }

        return $this->thread($request, $ticket, null);
    }

    private function thread(Request $request, Ticket $ticket, ?string $token): View|RedirectResponse
    {
        $settings = VendorSetting::current();
        abort_unless($settings->chat_enabled && ($token === null || $settings->tracking_enabled), 404);
        $public = $token !== null;
        $url = $public ? route('tracking.chat', $token) : route('vendor.tickets.chat', $ticket);
        if ($request->isMethod('post')) {
            abort_unless($ticket->isOpen(), 409);
            $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
            $message = new TicketMessage();
            $message->ticket_id = $ticket->id;
            $message->tracking_version = $ticket->tracking_version;
            $message->staff_id = $public ? null : $request->user()->id;
            $message->body = $data['body'];
            $message->save();

            return redirect()->to($url);
        }

        return view('ticket-chat', [
            'ticket' => $ticket,
            'url' => $url,
            'back' => $public ? route('tracking.show', $token) : route('vendor.tickets.show', $ticket),
            'canSend' => $ticket->isOpen() && ($public || VendorAccess::allows($request->user(), VendorPermission::TicketsUpdate, $ticket)),
            'messages' => TicketMessage::query()->where('ticket_id', $ticket->id)
                ->where('tracking_version', $ticket->tracking_version)->latest('id')->simplePaginate(30),
        ]);
    }
}
