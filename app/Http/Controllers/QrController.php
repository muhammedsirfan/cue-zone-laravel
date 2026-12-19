<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TicketResolution;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Models\Approval;
use App\Models\CallbackRequest;
use App\Models\ServiceDevice;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\VendorSetting;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\TicketNotifier;
use App\Support\Tickets\TicketRecords;
use App\Support\Tickets\TicketWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What scanning a device sticker opens. Staff of the device's shop go straight
 * to its history; anyone else is the customer, who proves the phone number the
 * device was booked under and then sees its visits' status, never staff notes.
 */
final class QrController extends Controller
{
    private const string SESSION_KEY = 'qr_verified';

    private const int VERIFIED_MINUTES = 30;

    /**
     * Digits only, and the local number alone is enough: a customer types
     * "050 123 4567" for "+971 50 123 4567".
     */
    public static function phoneMatches(string $stored, string $entered): bool
    {
        $stored = (string) preg_replace('/\D+/', '', $stored);
        $entered = mb_ltrim((string) preg_replace('/\D+/', '', $entered), '0');

        return mb_strlen($entered) >= 7 && $stored !== '' && str_ends_with($stored, $entered);
    }

    public function show(Request $request, string $token, VendorContext $context): Response|RedirectResponse
    {
        $device = $this->device($token, $context);
        $user = $request->user();

        if ($user instanceof User && $user->vendor_id === $device->vendor_id) {
            $redirect = $context->run($device->vendor, fn (): ?RedirectResponse => $this->staffDestination($user, $device));

            if ($redirect instanceof RedirectResponse) {
                return $redirect;
            }
        }

        $locale = $this->locale($request, $device);

        return $context->run($device->vendor, fn (): Response => Inertia::render('public/device-status', [
            'token' => $token,
            'locale' => $locale,
            'copy' => trans('tickets.status_page', [], $locale),
            'shop' => $this->shop($device),
            'device' => ['code' => $device->code, 'label' => $device->label],
            'verified' => $this->isVerified($request, $token),
            'visits' => $this->isVerified($request, $token) ? $this->visits($device, $locale) : [],
        ]));
    }

    public function verify(Request $request, string $token, VendorContext $context): RedirectResponse
    {
        $device = $this->device($token, $context);
        $data = $request->validate(['phone' => ['required', 'string', 'max:32']]);
        $locale = $this->locale($request, $device);

        // Per device and per visitor, so a stranger can neither brute-force one
        // sticker nor sweep many from one address.
        $keys = ['qr-verify:'.$device->id, 'qr-verify-ip:'.$request->ip()];

        foreach ($keys as $key) {
            if (RateLimiter::tooManyAttempts($key, 5)) {
                throw ValidationException::withMessages(['phone' => trans('tickets.status_page.too_many', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)], $locale)]);
            }
        }

        $phone = $context->run($device->vendor, fn (): string => $device->customer->phone);

        if (! self::phoneMatches($phone, $data['phone'])) {
            foreach ($keys as $key) {
                RateLimiter::hit($key, 15 * 60);
            }

            throw ValidationException::withMessages(['phone' => trans('tickets.status_page.mismatch', [], $locale)]);
        }

        RateLimiter::clear($keys[0]);
        $request->session()->put(self::SESSION_KEY.'.'.$token, now()->addMinutes(self::VERIFIED_MINUTES)->getTimestamp());

        return to_route('qr.show', ['token' => $token, 'lang' => $request->query('lang')]);
    }

    /** Approve or decline the estimate (SRS FR-TK-9), only after the phone check. */
    public function decide(Request $request, string $token, string $number, VendorContext $context): RedirectResponse
    {
        $device = $this->device($token, $context);
        abort_unless($this->isVerified($request, $token), 403);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $context->run($device->vendor, function () use ($device, $number, $data, $request): void {
            app()->setLocale($this->locale($request, $device));
            $ticket = $this->ticket($device, $number);
            // A second tap, or a stale page, must not answer twice.
            abort_unless($ticket->awaitsCustomerDecision(), 409);

            $approval = TicketRecords::approve($ticket, $data['decision'], $device->customer->name, 'tracking_link', $data['reason'] ?? null, null);
            TicketNotifier::customerActed(
                $ticket,
                "Customer {$approval->decision} the estimate on {$ticket->number}",
                $approval->reason ?? 'Answered from the status page.',
            );
        });

        return to_route('qr.show', ['token' => $token, 'lang' => $request->query('lang')]);
    }

    /** Ask the shop to ring back (SRS FR-AI-7), only after the phone check. */
    public function callback(Request $request, string $token, string $number, VendorContext $context): RedirectResponse
    {
        $device = $this->device($token, $context);
        abort_unless($this->isVerified($request, $token), 403);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $context->run($device->vendor, fn (): CallbackRequest => TicketWorkflow::requestCallback($this->ticket($device, $number), $data['note'] ?? null));

        return to_route('qr.show', ['token' => $token, 'lang' => $request->query('lang')]);
    }

    private function ticket(ServiceDevice $device, string $number): Ticket
    {
        $ticket = $device->tickets()->where('number', $number)->first();
        abort_unless($ticket instanceof Ticket, 404);

        return $ticket;
    }

    private function device(string $token, VendorContext $context): ServiceDevice
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1, 404);

        $device = $context->asPlatform(fn (): ?ServiceDevice => ServiceDevice::query()->with('vendor')->where('qr_token', $token)->first());

        // A suspended or closed shop's stickers go quiet with it.
        abort_if(! $device instanceof ServiceDevice || $device->vendor?->status->allowsSignIn() !== true, 404);

        return $device;
    }

    private function staffDestination(User $user, ServiceDevice $device): ?RedirectResponse
    {
        if (VendorAccess::allows($user, VendorPermission::Customers)) {
            return to_route('vendor.devices.show', $device);
        }

        $ticket = $device->openTicket();

        return $ticket instanceof Ticket && VendorAccess::allows($user, VendorPermission::TicketsView, $ticket)
            ? to_route('vendor.tickets.show', $ticket)
            : null;
    }

    private function isVerified(Request $request, string $token): bool
    {
        return (int) $request->session()->get(self::SESSION_KEY.'.'.$token, 0) > now()->getTimestamp();
    }

    private function locale(Request $request, ServiceDevice $device): string
    {
        $asked = $request->query('lang');

        if (in_array($asked, ['en', 'ar'], true)) {
            return $asked;
        }

        return in_array($device->vendor->locale, ['en', 'ar'], true) ? $device->vendor->locale : 'en';
    }

    /**
     * @return array{name: string, phone: ?string, address: ?string, logo: ?string}
     */
    private function shop(ServiceDevice $device): array
    {
        $settings = VendorSetting::current();

        return [
            'name' => $settings->display_name ?: $device->vendor->name,
            'phone' => $settings->phone ?: $device->vendor->phone,
            'address' => $settings->address ?: $device->vendor->address,
            'logo' => $settings->logoUrl(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function visits(ServiceDevice $device, string $locale): array
    {
        $currency = $device->vendor->currency;

        return $device->tickets()
            ->with([
                'events' => fn ($query) => $query->whereIn('type', ['status', 'reopened']),
                'publicNotes',
            ])
            ->withExists(['callbacks as callback_pending' => fn ($query) => $query->whereNull('handled_at')])
            ->latest('id')->limit(10)->get()
            ->map(fn (Ticket $ticket): array => [
                'number' => $ticket->number,
                'status' => $ticket->status->value,
                'status_label' => $ticket->status->customerLabel($locale),
                'step' => $ticket->status->step(),
                'problem' => $ticket->problem,
                'received_on' => $ticket->created_at?->toIso8601String(),
                'expected_delivery_on' => $ticket->expected_delivery_on?->toDateString(),
                'estimate' => $ticket->status === TicketStatus::Approval && $ticket->estimated_cost !== null ? "{$currency} {$ticket->estimated_cost}" : null,
                'amount_due' => $ticket->status === TicketStatus::Handover && $this->amountDue($ticket) !== null ? "{$currency} {$this->amountDue($ticket)}" : null,
                'can_decide' => $ticket->awaitsCustomerDecision(),
                // "The shop will start the work" is only true until the repair is done.
                'decision' => in_array($ticket->status, [TicketStatus::Approval, TicketStatus::Repair], true) ? $this->decision($ticket) : null,
                'can_request_callback' => $ticket->isOpen(),
                'callback_pending' => (bool) $ticket->getAttribute('callback_pending'),
                // Only notes staff marked for the customer; internal notes never reach this page.
                'notes' => $ticket->publicNotes->map(fn (TicketEvent $event): array => [
                    'id' => $event->id,
                    'note' => (string) $event->note,
                    'at' => $event->created_at?->toIso8601String(),
                ])->values()->all(),
                'history' => $ticket->events->map(fn (TicketEvent $event): array => [
                    'status' => TicketStatus::from((string) $event->to_status)->customerLabel($locale),
                    'at' => $event->created_at?->toIso8601String(),
                ])->values()->all(),
            ])->values()->all();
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
