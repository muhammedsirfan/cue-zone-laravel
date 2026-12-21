<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\VendorPermission;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Models\Booking;
use App\Models\Vendor;
use App\Models\VendorSetting;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Inertia\Response;

final class BookingController
{
    public function login(Request $request, Vendor $vendor, VendorContext $context, AuthenticatedSessionController $login): Response
    {
        abort_unless($vendor->status->allowsSignIn(), 404);

        return $context->run($vendor, function () use ($vendor, $login, $request) {
            $settings = VendorSetting::query()->first();

            return $login->create($request)->with('shop', [
                'name' => $settings?->display_name ?: $vendor->name,
                'logo' => $settings?->logoUrl(),
            ]);
        });
    }

    public function create(Vendor $vendor, VendorContext $context): View
    {
        abort_unless($vendor->status->allowsSignIn(), 404);

        return $context->run($vendor, function () use ($vendor) {
            $settings = VendorSetting::query()->where('bookings_enabled', true)->firstOrFail();

            return view('booking', [
                'vendor' => $vendor,
                'name' => $settings->display_name ?: $vendor->name,
                'logo' => $settings->logoUrl(),
                'phone' => $settings->phone,
                'languages' => $settings->voice_languages ?: ['en', 'ar', 'hi'],
                'voice' => $this->canCall($vendor, $settings),
            ]);
        });
    }

    private function canCall(Vendor $vendor, VendorSetting $settings): bool
    {
        return $settings->bookings_enabled && $settings->voice_enabled && filled(config('project.assistant.key'))
            && $vendor->subscription?->plan?->hasFeature(\App\Enums\PlanFeature::AiVoice)
            && \App\Support\Billing\VoiceWallet::available($vendor);
    }

    public function call(Request $request, Vendor $vendor, string $action, VendorContext $context): array
    {
        return $context->run($vendor, function () use ($request, $vendor, $action) {
            $session = 'booking-call.'.$vendor->id;
            if ($action === 'end') {
                $id = $request->validate(['call' => ['required', 'uuid']])['call'];
                abort_unless($request->session()->get($session) === $id, 404);
                DB::transaction(function () use ($id): void {
                    $call = \App\Models\CallSession::query()->where('uuid', $id)->whereNull('ticket_id')
                        ->where('channel', 'web')->lockForUpdate()->firstOrFail();
                    \App\Support\Billing\VoiceWallet::finish($call, ['outcome' => 'ended']);
                });
                $request->session()->forget($session);

                return ['ended' => true];
            }
            if ($request->session()->has($session)) {
                $running = \App\Models\CallSession::query()->where('uuid', $request->session()->get($session))
                    ->whereNull('ended_at')->where('created_at', '>', now()->subMinutes(10))->exists();
                abort_if($running, 409);
            }
            $settings = VendorSetting::current();
            abort_unless($vendor->status->allowsSignIn() && $this->canCall($vendor, $settings), 403);
            $language = $request->input('language');
            abort_unless(in_array($language, $settings->voice_languages ?: ['en', 'ar', 'hi'], true), 422);
            $call = DB::transaction(function () use ($vendor, $language) {
                $call = new \App\Models\CallSession();
                $call->reserved_minutes = \App\Support\Billing\VoiceWallet::reserve($vendor->id, $call);
                $call->language = $language;
                $call->channel = 'web';
                $call->save();

                return $call;
            });
            try {
                $details = \App\Support\Voice\WebAssistant::live(null, $language, $call->reserved_minutes * 60);
            } catch (\RuntimeException) {
                DB::transaction(fn () => \App\Support\Billing\VoiceWallet::finish(
                    \App\Models\CallSession::query()->lockForUpdate()->findOrFail($call->id), ['outcome' => 'failed'], true
                ));
                abort(503);
            }
            $request->session()->put($session, $call->uuid);

            return [...$details, 'call' => $call->uuid];
        });
    }

    public function store(Request $request, Vendor $vendor, VendorContext $context): RedirectResponse
    {
        abort_unless($vendor->status->allowsSignIn(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^\+?[\d ()-]+$/', 'regex:/(?:\D*\d){6,}/'],
            'email' => ['nullable', 'email', 'max:254'],
            'problem' => ['required', 'string', 'max:4000'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required_with:longitude', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_with:latitude', 'nullable', 'numeric', 'between:-180,180'],
        ]);

        $number = $context->run($vendor, fn () => DB::transaction(function () use ($data) {
            VendorSetting::query()->where('bookings_enabled', true)->lockForUpdate()->firstOrFail();
            $booking = new Booking($data);
            $booking->sequence = \App\Support\Tenancy\VendorSequence::next('booking');
            $booking->save();

            return 'B-'.$booking->sequence;
        }));

        return to_route('booking.create', $vendor->slug)->with('booking.'.$vendor->id, $number);
    }

    public function index(Request $request): View
    {
        VendorAccess::authorize($request->user(), VendorPermission::Bookings);
        $status = $request->query('status', 'new');
        abort_unless(in_array($status, ['new', 'dismissed', 'converted'], true), 404);

        return view('bookings', [
            'status' => $status,
            'bookings' => Booking::query()->with('ticket')->where('status', $status)->latest('id')->paginate(20)->withQueryString(),
            'canCreate' => VendorAccess::allows($request->user(), VendorPermission::TicketsCreate),
            'canView' => VendorAccess::allows($request->user(), VendorPermission::TicketsView),
        ]);
    }

    public function dismiss(Request $request, Booking $booking): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::Bookings);
        DB::transaction(fn () => Booking::query()->lockForUpdate()->findOrFail($booking->id)->handleOnce($request->user(), null));

        return to_route('vendor.bookings.index');
    }
}
