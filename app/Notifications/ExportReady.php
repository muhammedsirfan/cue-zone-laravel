<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategoryEnum;
use App\Models\DataExport;
use App\Traits\BroadcastsToInbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the requester a background export is ready, in their inbox and by mail.
 * The link is the authenticated exports page, not the file: opening it signed
 * out sends the person to sign in first, and a forwarded mail grants nothing.
 * A staff requester also gets it live, so the app shows a toast while open.
 */
final class ExportReady extends Notification implements ShouldQueue
{
    use BroadcastsToInbox {
        via as inboxChannels;
    }
    use Queueable;

    public function __construct(public readonly DataExport $export) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return [...$this->inboxChannels($notifiable), 'mail'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => NotificationCategoryEnum::Account->value,
            'title' => __('mail.export.subject'),
            'body' => __('mail.export.in_app', ['days' => config('exports.ttl_days')]),
            'link' => route('exports.index'),
            'export_uuid' => $this->export->uuid,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.export.subject'))
            ->line(__('mail.export.intro'))
            ->action(__('mail.export.action'), route('exports.index'))
            ->line(__('mail.export.expires', ['days' => config('exports.ttl_days')]))
            ->line(__('mail.export.not_you'));
    }
}
