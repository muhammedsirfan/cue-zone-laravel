<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\PlanFeature;
use App\Enums\ProjectRole;
use App\Enums\TicketResolution;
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
    public const array CUSTOMER_STATUSES = [TicketStatus::Approval, TicketStatus::Handover, TicketStatus::Cancelled];

    /** Status changes worth an email and a push to staff; the rest only ring the bell. */
    private const array STAFF_EMAIL_STATUSES = [TicketStatus::Approval, TicketStatus::Handover, TicketStatus::Cancelled];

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
        $kind = Workflow::find($from, $to)?->kind;
        $correction = in_array($kind, ['back', 'reopen'], true);
        $verb = match ($kind) {
            'reopen' => 'reopened as',
            'back' => 'moved back to',
            default => 'moved to',
        };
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
        } elseif (VendorSetting::current()->all_steps) {
            self::customer($ticket, $to, 'tracking_link');
        }
    }

    /** The item has left the shop: thank the customer. */
    public static function handedOver(Ticket $ticket, User $actor): void
    {
        $recipients = self::staffFor($ticket)->reject(fn (User $user): bool => $user->is($actor));

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new TicketActivity(self::snapshot($ticket, $actor, "Ticket {$ticket->number} is closed", "{$actor->name} handed the item back."), important: false));
        }

        self::customer($ticket, TicketStatus::Handover, 'delivered');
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

    public static function emailLink(Ticket $ticket, bool $manual = false): void
    {
        self::customer($ticket, $ticket->status, 'tracking_link', $manual);
    }

    private static function customer(Ticket $ticket, TicketStatus $to, ?string $key = null, bool $manual = false): void
    {
        if ($ticket->tracking_revoked_at || ! (VendorSetting::current()->tracking_enabled ?? true)) {
            return;
        }
        $ticket->loadMissing(['customer', 'vendor.subscription.plan']);
        $vendor = $ticket->vendor;
        $customer = $ticket->customer;
        $plan = $vendor->subscription?->plan;
        $settings = VendorSetting::current();
        $email = $manual || $settings->email_updates ? $customer->email : null;
        $sms = $settings->sms_updates && $key !== 'tracking_link' && $plan?->hasFeature(PlanFeature::Sms) === true;

        if (! $sms && blank($email)) {
            return;
        }

        $locale = in_array($customer->preferred_language, ['en', 'ar'], true) ? $customer->preferred_language : 'en';
        // Which message of lang/{en,ar}/tickets.php this is.
        $key ??= match ($to) {
            TicketStatus::Approval => 'diagnosed',
            TicketStatus::Handover => 'ready',
            default => 'cancelled',
        };
        $amount = match ($key) {
            'diagnosed' => $ticket->estimated_cost,
            'ready' => $ticket->resolution === TicketResolution::Repaired ? $ticket->estimated_cost : null,
            default => null,
        };

        NotifyCustomerOfTicket::dispatch([
            'locale' => $locale,
            'status' => $to->value,
            'template' => $key,
            'phone' => $sms ? $customer->phone : null,
            'email' => $email,
            'vendor_id' => $ticket->vendor_id,
            'ticket_id' => $ticket->id,
            'tracking_version' => $ticket->tracking_version,
            'event_key' => $manual ? (string) \Illuminate\Support\Str::uuid() : $key.'-'.$to->value.'-'.$ticket->stage_seq,
            'shop' => VendorSetting::current()->display_name ?: $vendor->name,
            'number' => $ticket->number,
            'item' => $ticket->item_summary,
            'amount' => $amount === null ? '' : "{$vendor->currency} {$amount}",
            'link' => TicketLinks::trackingUrl($ticket),
        ])->afterCommit();
    }

    /**
     * @return array{uuid: string, number: string, item: string, shop: string, actor: string, title: string, body: string}
     */
    private static function snapshot(Ticket $ticket, User|string $actor, string $title, string $body): array
    {
        $ticket->loadMissing(['vendor']);

        return [
            'uuid' => $ticket->uuid,
            'number' => $ticket->number,
            'item' => $ticket->item_summary,
            'shop' => VendorSetting::current()->display_name ?: $ticket->vendor->name,
            'actor' => $actor instanceof User ? $actor->name : $actor,
            'title' => $title,
            'body' => $body,
        ];
    }
}
