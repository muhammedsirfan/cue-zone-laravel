<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CallSession;
use App\Support\Billing\VoiceWallet;
use App\Models\Ticket;
use App\Models\VendorCustomer;
use App\Models\VendorSetting;
use App\Support\Tickets\TicketWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AgentController
{
    private function result(array $data): array
    {
        return ['ok' => true, 'data' => $data];
    }

    public function config(Request $request): array
    {
        $shop = $request->attributes->get('agent_key')->vendor;
        $settings = VendorSetting::current();

        return $this->result([
            'name' => $settings->display_name ?: $shop->name,
            'timezone' => $shop->timezone,
            'languages' => $settings->voice_languages ?? ['en'],
            'greeting' => $settings->voice_greeting,
        ]);
    }

    public function lookup(Request $request): array
    {
        $data = $request->validate([
            'ticketNumber' => ['required', 'string', 'max:40'],
            'callerPhone' => ['required', 'string', 'min:6', 'max:40'],
        ]);
        $ticket = Ticket::query()->where('number', $data['ticketNumber'])->first();
        $phone = VendorCustomer::normalisePhone($data['callerPhone']);
        if (! $ticket || strlen($phone) < 6 || $ticket->customer->phone !== $phone) {
            return $this->result(['verified' => false]);
        }

        return $this->result([
            'verified' => true,
            'ticketNumber' => $ticket->number,
            'status' => $ticket->status->customerLabel('en'),
            'expectedDelivery' => $ticket->expected_delivery_on?->toDateString(),
            'recordingConsent' => $ticket->customer->recording_consent,
        ]);
    }

    public function note(Request $request, string $number): array
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $ticket = Ticket::query()->where('number', $number)->firstOrFail();
        $ticket->events()->create([
            'type' => 'note',
            'is_public' => false,
            'note' => $data['body'],
            'data' => ['source' => 'voice', 'key_id' => $request->attributes->get('agent_key')->id],
        ]);

        return $this->result(['saved' => true]);
    }

    public function callback(Request $request, string $number): array
    {
        $data = $request->validate(['preferredTime' => ['nullable', 'string', 'max:200'], 'note' => ['nullable', 'string', 'max:1000']]);
        $ticket = Ticket::query()->where('number', $number)->firstOrFail();
        $note = implode(' - ', array_filter([$data['preferredTime'] ?? null, $data['note'] ?? null]));
        $callback = TicketWorkflow::requestCallback($ticket, $note, 'voice');

        return $this->result(['id' => $callback->uuid]);
    }

    public function start(Request $request): array
    {
        $data = $request->validate([
            'channel' => ['in:phone,web'],
            'language' => ['in:en,ar,hi'],
            'callerPhone' => ['nullable', 'string', 'max:40'],
            'externalId' => ['nullable', 'string', 'max:200'],
        ]);
        $key = $request->attributes->get('agent_key');
        $call = DB::transaction(function () use ($data, $key) {
            $key->newQuery()->lockForUpdate()->whereNull('revoked_at')->findOrFail($key->id);
            if (filled($data['externalId'] ?? null)) {
                $existing = CallSession::query()->where('agent_api_key_id', $key->id)->where('external_id', $data['externalId'])->first();
                if ($existing) {
                    return $existing;
                }
            }
            $call = new CallSession();
            $call->reserved_minutes = VoiceWallet::reserve($key->vendor_id, $call);
            $call->agent_api_key_id = $key->id;
            $call->external_id = $data['externalId'] ?? null;
            $call->language = $data['language'] ?? 'en';
            $call->channel = $data['channel'] ?? 'phone';
            $call->last_four = substr(preg_replace('/\D/', '', $data['callerPhone'] ?? ''), -4) ?: null;
            $call->save();

            return $call;
        });

        return $this->result(['id' => $call->uuid, 'maxSeconds' => $call->reserved_minutes * 60]);
    }

    public function end(Request $request, string $id): array
    {
        $data = $request->validate([
            'durationSeconds' => ['required', 'integer', 'between:0,14400'],
            'outcome' => ['required', 'in:status_given,note_added,callback_requested,not_verified,handed_to_staff,failed,booking_created'],
            'summary' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $id, $data): void {
            $call = CallSession::query()->where('agent_api_key_id', $request->attributes->get('agent_key')->id)
                ->where('uuid', $id)->lockForUpdate()->firstOrFail();
            VoiceWallet::finish($call, $data);
        });

        return $this->result(['id' => $id, 'ended' => true]);
    }
}
