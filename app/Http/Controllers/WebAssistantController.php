<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CallSession;
use App\Models\VendorSetting;
use App\Support\Billing\VoiceWallet;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\TicketLinks;
use App\Support\Tickets\TicketWorkflow;
use App\Support\Voice\WebAssistant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

final class WebAssistantController
{
    public function handle(Request $request, VendorContext $context, string $token, string $action = 'open'): mixed
    {
        $ticket = TicketLinks::resolve($token, TicketLinks::TRACK);
        abort_unless($ticket?->vendor?->status->allowsSignIn(), 404);

        return $context->run($ticket->vendor, function () use ($request, $ticket, $token, $action) {
            if ($action === 'end') {
                $data = $request->validate(['call' => ['required', 'uuid']]);
                DB::transaction(function () use ($ticket, $data): void {
                    $call = CallSession::query()->where('channel', 'web')->where('ticket_id', $ticket->id)
                        ->where('tracking_version', $ticket->tracking_version)->where('uuid', $data['call'])
                        ->lockForUpdate()->firstOrFail();
                    VoiceWallet::finish($call, ['outcome' => 'ended']);
                });

                return response()->json(['ended' => true]);
            }
            $features = WebAssistant::features($ticket);
            abort_unless($features['chat'], 404);
            $languages = VendorSetting::current()->voice_languages ?: ['en', 'ar', 'hi'];
            if ($action === 'open') {
                return view('assistant', compact('ticket', 'token', 'features', 'languages'));
            }
            if ($action === 'callback') {
                TicketWorkflow::requestCallback($ticket, 'Requested a person through the assistant.', 'assistant');

                return response()->json(['saved' => true]);
            }
            $language = $request->input('language');
            abort_unless(in_array($language, $languages, true), 422);
            $limit = 'assistant:'.$ticket->id.':'.$action;
            abort_if(RateLimiter::tooManyAttempts($limit, $action === 'start' ? 3 : 30), 429);
            RateLimiter::hit($limit, 600);
            if ($action === 'chat') {
                $data = $request->validate(['message' => ['required', 'string', 'max:1000']]);
                try {
                    $reply = WebAssistant::reply($ticket, $language, $data['message']);
                    $session = 'chat.'.$ticket->uuid.'.'.$ticket->tracking_version;
                    $id = $request->session()->get($session, (string) \Illuminate\Support\Str::uuid());
                    VoiceWallet::beginChat($ticket->vendor_id, $id);
                    $request->session()->put($session, $id);

                    return response()->json(['text' => $reply]);
                } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                    throw $e;
                } catch (RuntimeException) {
                    abort(503, 'Assistant unavailable');
                }
            }

            abort_unless($action === 'start' && $features['call'], 403);
            $call = DB::transaction(function () use ($ticket, $language) {
                $call = new CallSession();
                $call->reserved_minutes = VoiceWallet::reserve($ticket->vendor_id, $call);
                $call->channel = 'web';
                $call->ticket_id = $ticket->id;
                $call->tracking_version = $ticket->tracking_version;
                $call->language = $language;
                $call->save();

                return $call;
            });
            try {
                $session = WebAssistant::live($ticket, $language, 60 * $call->reserved_minutes);
            } catch (RuntimeException) {
                DB::transaction(fn () => VoiceWallet::finish(CallSession::query()->lockForUpdate()->findOrFail($call->id), ['outcome' => 'failed'], true));
                abort(503, 'Call unavailable');
            }

            return response()->json([...$session, 'call' => $call->uuid])->header('Cache-Control', 'no-store');
        });
    }
}
