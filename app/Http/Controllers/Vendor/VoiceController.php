<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Contracts\VoiceAgentDriver;
use App\Enums\PlanFeature;
use App\Models\AgentApiKey;
use App\Models\CallSession;
use App\Models\VendorSetting;
use App\Support\Tenancy\VendorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class VoiceController
{
    private function included(VendorContext $context): bool
    {
        return $context->vendor()?->subscription?->plan?->hasFeature(PlanFeature::AiVoice) === true;
    }

    public function index(VendorContext $context, VoiceAgentDriver $driver): View
    {
        abort_unless($context->hasVendor(), 403);

        return view('voice', [
            'usage' => \App\Support\Billing\UsageSummary::forVendor($context->vendor()),
            'activity' => \Illuminate\Support\Facades\DB::table('agent_activity')->where('vendor_id', $context->id())->latest('id')->limit(20)->get(),
            'balance' => \App\Support\Billing\VoiceWallet::balance($context->id()),
            'included' => $this->included($context),
            'driver' => $driver->name(),
            'settings' => VendorSetting::current(),
            'keys' => AgentApiKey::query()->latest('id')->get(),
            'calls' => CallSession::query()->latest('id')->simplePaginate(25),
        ]);
    }

    public function update(Request $request, VendorContext $context): RedirectResponse
    {
        abort_unless($this->included($context), 403);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'languages' => ['required', 'array', 'min:1', 'max:3'],
            'languages.*' => ['distinct', 'in:en,ar,hi'],
            'greeting' => ['nullable', 'string', 'max:500'],
        ]);
        $settings = VendorSetting::current();
        $settings->voice_enabled = $request->boolean('enabled');
        $settings->voice_languages = array_values($data['languages']);
        $settings->voice_greeting = $data['greeting'] ?? null;
        $settings->save();

        return to_route('vendor.voice');
    }

    public function issue(Request $request, VendorContext $context): Response
    {
        abort_unless($this->included($context), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $secret = 'qz_'.Str::random(64);
        $key = new AgentApiKey();
        $key->name = $data['name'];
        $key->digest = hash('sha256', $secret);
        $key->suffix = substr($secret, -6);
        $key->save();

        return response()->view('voice-key', ['secret' => $secret])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function revoke(int $id): RedirectResponse
    {
        $key = AgentApiKey::query()->whereNull('revoked_at')->findOrFail($id);
        $key->revoked_at = now();
        $key->save();

        return to_route('vendor.voice');
    }
}
