<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Vendor;
use App\Support\Billing\Billing;
use App\Support\Billing\StaffPricing;
use App\Support\Billing\VoiceWallet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class SubscriptionToolsController
{
    public function show(Vendor $vendor): View
    {
        $subscription = $vendor->subscription()->firstOrFail();

        return view('subscription-tools', [
            'vendor' => $vendor,
            'subscription' => $subscription,
            'plans' => Plan::query()->where('status', 1)->where('currency', $subscription->currency)->get(),
            'reference' => Str::uuid()->toString(),
            'balance' => VoiceWallet::balance($vendor->id),
            'entries' => DB::table('voice_ledger')->where('vendor_id', $vendor->id)->latest('id')->limit(25)->get(),
        ]);
    }

    public function update(Request $request, Vendor $vendor): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:plan,trial,minutes'],
            'plan' => ['required_if:action,plan', 'uuid'],
            'through' => ['required_if:action,trial', 'date_format:Y-m-d', 'after_or_equal:today'],
            'minutes' => ['required_if:action,minutes', 'integer', 'between:1,100000'],
            'reference' => ['required_if:action,minutes', 'uuid'],
        ]);
        DB::transaction(function () use ($request, $vendor, $data): void {
            $subscription = Subscription::query()->where('vendor_id', $vendor->id)->lockForUpdate()->firstOrFail();
            if ($data['action'] === 'minutes') {
                VoiceWallet::topUp($vendor, (int) $data['minutes'], $data['reference'], $request->user()->id);

                return;
            }
            if ($data['action'] === 'trial') {
                $end = \Illuminate\Support\Carbon::parse($data['through']);
                if (! $subscription->trial_ends_on || $end->lte($subscription->trial_ends_on) || $subscription->payments()->exists()) {
                    throw ValidationException::withMessages(['through' => 'Only unpaid trials can be extended beyond their current end date.']);
                }
                $subscription->update(['trial_ends_on' => $end, 'renews_on' => $end->copy()->addDay(), 'last_alert' => null]);
            } else {
                $plan = Plan::query()->where('uuid', $data['plan'])->where('currency', $subscription->currency)->where('status', 1)->firstOrFail();
                $users = $vendor->users()->where('status', 1)->count();
                $roles = DB::table('vendor_roles')->where('vendor_id', $vendor->id)->count();
                if ($users > $plan->max_users || $roles > $plan->max_roles) {
                    throw ValidationException::withMessages(['plan' => 'This plan cannot accommodate the current users or roles.']);
                }
                $subscription->update([
                    'plan_id' => $plan->id, 'offer_id' => null,
                    'monthly_amount' => StaffPricing::amount($plan, null, $users),
                ]);
            }
            Billing::refresh($vendor->refresh(), today(), notify: false);
        });

        return to_route('admin.subscription-tools', $vendor)->with('saved', true);
    }
}
