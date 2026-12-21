<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TicketResolution;
use App\Enums\TicketStatus;
use App\Models\Approval;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketItem;
use App\Models\VendorSetting;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\CustomFields;
use App\Support\Tickets\TicketLinks;
use App\Support\Tickets\TicketNotifier;
use App\Support\Tickets\TicketRecords;
use App\Support\Tickets\TicketWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The customer's tracking page (/t/…). The signed link is the proof: whoever
 * holds it sees this one ticket's progress, never staff notes, and may answer
 * the estimate or ask for a call back. A revoked or forged link is a 404.
 */
final class TrackingController extends Controller
{
    public function show(Request $request, string $token, VendorContext $context): Response
    {
        $ticket = $this->ticket($token);
        $locale = $this->locale($request, $ticket);

        return $context->run($ticket->vendor, fn (): Response => Inertia::render('public/tracking', [
            'token' => $token,
            'assistantUrl' => \App\Support\Voice\WebAssistant::features($ticket)['chat'] ? route('assistant.open', $token) : null,
            'chatUrl' => VendorSetting::current()->chat_enabled ? route('tracking.chat', $token) : null,
            'locale' => $locale,
            'copy' => trans('tickets.status_page', [], $locale),
            'shop' => $this->shop($ticket),
            'ticket' => $this->present($ticket, $locale),
        ]));
    }

    /** Approve or decline the estimate. */
    public function decide(Request $request, string $token, VendorContext $context): RedirectResponse
    {
        $ticket = $this->ticket($token);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $context->run($ticket->vendor, function () use ($ticket, $data, $request): void {
            app()->setLocale($this->locale($request, $ticket));
            // A second tap, or a stale page, must not answer twice.
            abort_unless($ticket->awaitsCustomerDecision(), 409);

            $approval = TicketRecords::approve($ticket, $data['decision'], $ticket->customer->name, 'tracking_link', $data['reason'] ?? null, null);
            TicketNotifier::customerActed(
                $ticket,
                "Customer {$approval->decision} the estimate on {$ticket->number}",
                $approval->reason ?? 'Answered from the tracking page.',
            );
        });

        return to_route('tracking.show', ['token' => $token, 'lang' => $request->query('lang')]);
    }

    /** Ask the shop to ring back. */
    public function callback(Request $request, string $token, VendorContext $context): RedirectResponse
    {
        $ticket = $this->ticket($token);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $context->run($ticket->vendor, function () use ($ticket, $data): void {
            abort_unless($ticket->isOpen(), 409);
            TicketWorkflow::requestCallback($ticket, $data['note'] ?? null);
        });

        return to_route('tracking.show', ['token' => $token, 'lang' => $request->query('lang')]);
    }

    private function ticket(string $token): Ticket
    {
        $ticket = TicketLinks::resolve($token, TicketLinks::TRACK);

        // A suspended or closed shop's links go quiet with it.
        abort_if(! $ticket instanceof Ticket || $ticket->vendor?->status->allowsSignIn() !== true, 404);

        abort_unless(app(VendorContext::class)->run($ticket->vendor, fn () => VendorSetting::current()->tracking_enabled ?? true), 404);

        return $ticket;
    }

    private function locale(Request $request, Ticket $ticket): string
    {
        $asked = $request->query('lang');

        if (in_array($asked, ['en', 'ar'], true)) {
            return $asked;
        }

        return in_array($ticket->vendor->locale, ['en', 'ar'], true) ? (string) $ticket->vendor->locale : 'en';
    }

    /**
     * @return array{name: string, phone: ?string, address: ?string, logo: ?string}
     */
    private function shop(Ticket $ticket): array
    {
        $settings = VendorSetting::current();

        return [
            'name' => $settings->display_name ?: (string) $ticket->vendor?->name,
            'phone' => $settings->phone ?: $ticket->vendor?->phone,
            'address' => $settings->address ?: $ticket->vendor?->address,
            'logo' => $settings->logoUrl(),
            'website' => $settings->website ?? null,
            'color' => $settings->brand_color,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Ticket $ticket, string $locale): array
    {
        $preferences = VendorSetting::current();
        $names = $locale === 'en' ? $preferences->step_names : [];
        $ticket->load([
            'serviceType',
            'items',
            'events' => fn ($query) => $query->whereIn('type', ['created', 'status', 'reopened']),
            'publicNotes',
        ])->loadExists(['callbacks as callback_pending' => fn ($query) => $query->whereNull('handled_at')]);
        $currency = $ticket->vendor?->currency;
        $amountDue = $this->amountDue($ticket);

        return [
            'number' => $ticket->number,
            'status' => $ticket->status->value,
            'status_label' => $names[$ticket->status->value] ?? $ticket->status->customerLabel($locale),
            'step' => $ticket->status->step(),
            'steps' => collect(TicketStatus::cases())
                ->reject(fn (TicketStatus $status): bool => $status === TicketStatus::Cancelled)
                ->map(fn (TicketStatus $status): string => $names[$status->value] ?? $status->customerLabel($locale))->values(),
            'on_hold' => $ticket->on_hold,
            'problem' => $preferences->show_items ? $ticket->problem : '',
            'service_type' => $ticket->serviceType->name,
            'items' => ! $preferences->show_items ? [] : $ticket->items->map(fn (TicketItem $item): array => ['label' => $item->label(), 'problem' => $item->problem])->values(),
            'details' => ! $preferences->show_items ? [] : CustomFields::display($ticket->serviceType, $ticket->custom_fields, publicOnly: true),
            'received_on' => $ticket->created_at?->toIso8601String(),
            'expected_delivery_on' => ! $preferences->show_delivery ? null : $ticket->expected_delivery_on?->toDateString(),
            'estimate' => $ticket->status === TicketStatus::Approval && $ticket->estimated_cost !== null ? "{$currency} {$ticket->estimated_cost}" : null,
            'amount_due' => $ticket->status === TicketStatus::Handover && $amountDue !== null ? "{$currency} {$amountDue}" : null,
            'can_decide' => $ticket->awaitsCustomerDecision(),
            // "The shop will start the work" is only true until the repair is done.
            'decision' => in_array($ticket->status, [TicketStatus::Approval, TicketStatus::Repair], true) ? $this->decision($ticket) : null,
            'can_request_callback' => $ticket->isOpen(),
            'callback_pending' => (bool) $ticket->getAttribute('callback_pending'),
            // Only notes staff marked for the customer; internal notes never reach this page.
            'notes' => ! $preferences->show_notes ? [] : $ticket->publicNotes->map(fn (TicketEvent $event): array => [
                'id' => $event->id,
                'note' => (string) $event->note,
                'at' => $event->created_at?->toIso8601String(),
            ])->values(),
            'history' => $ticket->events->reverse()->map(fn (TicketEvent $event): array => [
                'id' => $event->id,
                'status' => $names[$event->to_status] ?? TicketStatus::from((string) $event->to_status)->customerLabel($locale),
                'at' => $event->created_at?->toIso8601String(),
            ])->values(),
        ];
    }

    private function amountDue(Ticket $ticket): ?string
    {
        if ($ticket->final_amount !== null) {
            return (string) $ticket->final_amount;
        }

        // A refused or failed repair is handed back without the estimate being owed.
        return $ticket->resolution === TicketResolution::Repaired && $ticket->estimated_cost !== null ? (string) $ticket->estimated_cost : null;
    }

    private function decision(Ticket $ticket): ?string
    {
        $approval = $ticket->currentApproval();

        return $approval instanceof Approval ? $approval->decision : null;
    }
}
