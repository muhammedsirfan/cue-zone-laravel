<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Notifications\CustomerTicketUpdate;
use App\Support\Sms\SmsGate;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;

/**
 * Tells a shop's customer about their ticket: SMS when the shop's plan includes
 * it, email when the customer gave an address. Customers have no account, so
 * this carries everything it needs instead of models.
 */
final class NotifyCustomerOfTicket implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array{locale: string, status: string, template?: string, phone: ?string, email: ?string, shop: string, number: string, device: string, amount: string, link: string}  $message
     */
    public function __construct(public readonly array $message) {}

    /**
     * @param  array{locale: string, status: string, template?: string, shop: string, number: string, device: string, amount: string, link: string}  $message
     */
    public static function text(array $message): string
    {
        return Lang::get('tickets.message.'.($message['template'] ?? $message['status']), [
            'shop' => $message['shop'],
            'number' => $message['number'],
            'device' => $message['device'],
            'amount' => $message['amount'],
            'link' => $message['link'],
        ], $message['locale']);
    }

    public function handle(SmsGate $sms): void
    {
        $text = self::text($this->message);

        if ($this->message['phone'] !== null) {
            $sms->sendCampaign($this->message['phone'], $text);
        }

        if (filled($this->message['email'])) {
            Notification::route('mail', $this->message['email'])->notifyNow(new CustomerTicketUpdate($this->message, $text));
        }
    }
}
