<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\PlanFeature;
use App\Enums\ProjectRole;
use App\Enums\TicketStatus;
use App\Jobs\NotifyCustomerOfTicket;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VendorSetting;
use App\Notifications\TicketActivity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Who hears about a ticket. Staff: the assignee when assigned; the assignee and
 * the Vendor Admins on a status change, by email only for the steps that need
 * action. The customer: a message at the steps they care about. Nobody is told
 * about their own action.
 */
final class TicketNotifier
{
    /** Steps the customer is told about. */
    public const array CUSTOMER_STATUSES = [TicketStatus::Diagnosed, TicketStatus::Ready, TicketStatus::Delivered, TicketStatus::Cancelled];

    /** Status changes worth an email and a push to staff; the rest only ring the bell. */
    private const array STAFF_EMAIL_STATUSES = [TicketStatus::Diagnosed, TicketStatus::Ready, TicketStatus::Cancelled];

    public static function assigned(Ticket $ticket, User $assignee, User $actor): void
    {
        if ($assignee->is($actor)) {
            return;
        }

        Notification::send($assignee, new TicketActivity(self::snapshot(
            $ticket,
            $actor,
            "Ticket {$ticket->number} assigned to you",
            "{$actor->name} assigned you ticket {$ticket->number}: {$ticket->problem}",
        ), important: true));
    }

    public static function statusChanged(Ticket $ticket, TicketStatus $from, TicketStatus $to, User $actor, ?string $note): void
    {
        $correction = $from->isCorrectionTo($to);
        $verb = $from->isClosed() ? 'reopened as' : ($correction ? 'moved back to' : 'moved to');
        $body = "{$actor->name} {$verb} {$to->label()} (was {$from->label()}).".($note === null ? '' : " Reason: {$note}");

        $recipients = self::staffFor($ticket)->reject(fn (User $user): bool => $user->is($actor));

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new TicketActivity(
                self::snapshot($ticket, $actor, "Ticket {$ticket->number} is {$to->label()}", $body),
                important: $correction || in_array($to, self::STAFF_EMAIL_STATUSES, true),
            ));
        }

        if (in_array($to, self::CUSTOMER_STATUSES, true)) {
            self::customer($ticket, $to);
        }
    }

    /** Something the customer did on the status page, for the assignee and the Vendor Admins. */
    public static function customerActed(Ticket $ticket, string $title, string $body): void
    {
        $recipients = self::staffFor($ticket);

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new TicketActivity(self::snapshot($ticket, 'Customer', $title, $body), important: true));
        }
    }

    /**
     * The assignee and every active Vendor Admin of the ticket's shop.
     *
     * @return Collection<int, User>
     */
    private static function staffFor(Ticket $ticket): Collection
    {
        $admins = User::query()
            ->where('vendor_id', $ticket->vendor_id)
            ->where('status', 1)
            ->role(ProjectRole::VendorAdmin->value)
            ->get();

        $assignee = $ticket->assigned_to === null ? null : User::query()->where('status', 1)->find($ticket->assigned_to);

        return $admins->push($assignee)->filter()->unique('id')->values();
    }

    private static function customer(Ticket $ticket, TicketStatus $to): void
    {
        $ticket->loadMissing(['customer', 'device', 'vendor.subscription.plan']);
        $vendor = $ticket->vendor;
        $customer = $ticket->customer;
        $plan = $vendor->subscription?->plan;
        $sms = $plan?->hasFeature(PlanFeature::Sms) === true;

        if (! $sms && blank($customer->email)) {
            return;
        }

        $locale = in_array($customer->preferred_language, ['en', 'ar'], true) ? $customer->preferred_language : 'en';
        $amount = match ($to) {
            TicketStatus::Diagnosed => $ticket->estimated_cost,
            TicketStatus::Ready => $ticket->final_amount,
            default => null,
        };

        NotifyCustomerOfTicket::dispatch([
            'locale' => $locale,
            'status' => $to->value,
            'phone' => $sms ? $customer->phone : null,
            'email' => $customer->email,
            'shop' => VendorSetting::current()->display_name ?: $vendor->name,
            'number' => $ticket->number,
            'device' => $ticket->device->label,
            'amount' => $amount === null ? '' : "{$vendor->currency} {$amount}",
            'link' => DeviceQr::url($ticket->device),
        ])->afterCommit();
    }

    /**
     * @return array{uuid: string, number: string, device: string, shop: string, actor: string, title: string, body: string}
     */
    private static function snapshot(Ticket $ticket, User|string $actor, string $title, string $body): array
    {
        $ticket->loadMissing(['device', 'vendor']);

        return [
            'uuid' => $ticket->uuid,
            'number' => $ticket->number,
            'device' => "{$ticket->device->code} · {$ticket->device->label}",
            'shop' => VendorSetting::current()->display_name ?: $ticket->vendor->name,
            'actor' => $actor instanceof User ? $actor->name : $actor,
            'title' => $title,
            'body' => $body,
        ];
    }
}
