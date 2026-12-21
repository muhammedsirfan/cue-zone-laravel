<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategoryEnum;
use App\Enums\VendorStatus;
use App\Models\Subscription;
use App\Models\Vendor;
use App\Traits\BroadcastsToInbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Subscription reminder (SRS FR-PL-5): due soon, overdue or suspended. The
 * Vendor Admin gets it by email and in the inbox; Super Admins in the inbox.
 */
final class SubscriptionAlert extends Notification implements ShouldQueue
{
    use BroadcastsToInbox {
        via as inboxChannels;
    }
    use Queueable;

    public function __construct(
        public readonly Vendor $vendor,
        public readonly Subscription $subscription,
        public readonly VendorStatus $status,
        public readonly bool $forPlatform,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->forPlatform ? $this->inboxChannels($notifiable) : [...$this->inboxChannels($notifiable), 'mail'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => NotificationCategoryEnum::Account->value,
            'title' => $this->title(),
            'body' => $this->body(),
            'link' => $this->forPlatform ? route('admin.vendors.show', $this->vendor->uuid) : route('vendor.subscription'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->line($this->body())
            ->action('View subscription', route('vendor.subscription'));
    }

    private function title(): string
    {
        $prefix = $this->forPlatform ? $this->vendor->name.': ' : '';

        return $prefix.match ($this->status) {
            VendorStatus::Trial => 'Your trial is ending soon',
            VendorStatus::Overdue => 'Subscription payment overdue',
            VendorStatus::Suspended => 'Account suspended for non-payment',
            default => 'Subscription payment due soon',
        };
    }

    private function body(): string
    {
        $amount = $this->subscription->currency.' '.$this->subscription->monthly_amount;
        $due = $this->subscription->renews_on->format('j M Y');

        return match ($this->status) {
            VendorStatus::Trial => "Your trial ends on {$this->subscription->trial_ends_on->format('j M Y')}. The first payment of {$amount} is due on {$due}.",
            VendorStatus::Overdue => "The monthly charge of {$amount} was due on {$due}. Please pay before {$this->subscription->graceEndsOn()->format('j M Y')} to avoid suspension.",
            VendorStatus::Suspended => "The monthly charge of {$amount} due on {$due} was not received, so the account is suspended. It reopens as soon as the payment is recorded.",
            default => "The monthly charge of {$amount} is due on {$due}.",
        };
    }
}
