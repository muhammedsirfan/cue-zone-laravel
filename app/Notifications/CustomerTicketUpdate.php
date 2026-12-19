<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TicketStatus;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The email copy of a customer's ticket update, in the customer's language. */
final class CustomerTicketUpdate extends Notification
{
    /**
     * @param  array{locale: string, status: string, shop: string, number: string, link: string}  $message
     */
    public function __construct(public readonly array $message, public readonly string $text) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = $this->message['locale'];

        return (new MailMessage)
            ->subject(trans('tickets.message.subject', [
                'shop' => $this->message['shop'],
                'number' => $this->message['number'],
                'status' => TicketStatus::from($this->message['status'])->customerLabel($locale),
            ], $locale))
            ->greeting($this->message['shop'])
            ->line($this->text)
            ->action(trans('tickets.message.track', [], $locale), $this->message['link'])
            ->salutation($this->message['shop']);
    }
}
