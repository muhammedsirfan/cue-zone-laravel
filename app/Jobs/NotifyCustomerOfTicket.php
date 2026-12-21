<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Notifications\CustomerTicketUpdate;
use App\Support\Sms\SmsGate;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Notification;

/**
 * Tells a shop's customer about their ticket: SMS when the shop's plan includes
 * it, email when the customer gave an address. Customers have no account, so
 * this carries everything it needs instead of models.
 */
final class NotifyCustomerOfTicket implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array{locale: string, status: string, template?: string, phone: ?string, email: ?string, shop: string, number: string, item: string, amount: string, link: string}  $message
     */
    public function __construct(public readonly array $message) {}

    /**
     * @param  array{locale: string, status: string, template?: string, shop: string, number: string, item: string, amount: string, link: string}  $message
     */
    public static function text(array $message): string
    {
        return Lang::get('tickets.message.'.($message['template'] ?? $message['status']), [
            'shop' => $message['shop'],
            'number' => $message['number'],
            'item' => $message['item'],
            'amount' => $message['amount'],
            'link' => $message['link'],
        ], $message['locale']);
    }

    public function handle(SmsGate $sms): void
    {
        if (isset($this->message['ticket_id'])) {
            $valid = DB::table('tickets')->join('vendor_settings', 'vendor_settings.vendor_id', '=', 'tickets.vendor_id')
                ->where('tickets.id', $this->message['ticket_id'])->where('tickets.vendor_id', $this->message['vendor_id'])
                ->where('tracking_version', $this->message['tracking_version'])->whereNull('tracking_revoked_at')
                ->where('tracking_enabled', true)->exists();
            if (! $valid) {
                return;
            }
        }
        $text = self::text($this->message);

        if ($this->message['phone'] !== null) {
            $this->deliver('sms', fn () => $sms->sendCampaign($this->message['phone'], $text)['status']);
        }

        if (filled($this->message['email'])) {
            $this->deliver('email', function () use ($text): string {
                Notification::route('mail', $this->message['email'])->notifyNow(new CustomerTicketUpdate($this->message, $text));

                return 'sent';
            });
        }
    }
    private function deliver(string $channel, callable $send): void
    {
        if (! isset($this->message['event_key'])) {
            $send();

            return;
        }
        $identity = [
            'ticket_id' => $this->message['ticket_id'], 'vendor_id' => $this->message['vendor_id'],
            'event_key' => $this->message['event_key'], 'channel' => $channel,
        ];
        $query = DB::table('ticket_deliveries')->where($identity);
        DB::table('ticket_deliveries')->insertOrIgnore([
            ...$identity, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $claimed = (clone $query)->whereIn('status', ['pending', 'retry'])
            ->update(['status' => 'sending', 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        try {
            $status = $send();
        } catch (\Throwable $error) {
            $query->update(['status' => 'retry', 'updated_at' => now()]);
            throw $error;
        }
        $query->update(['status' => $status, 'updated_at' => now()]);
    }
}
