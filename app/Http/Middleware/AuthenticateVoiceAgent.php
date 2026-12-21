<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\PlanFeature;
use App\Models\AgentApiKey;
use App\Models\VendorSetting;
use App\Support\Tenancy\VendorContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateVoiceAgent
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = $request->bearerToken();
        abort_unless(is_string($secret) && str_starts_with($secret, 'qz_'), 401);
        $context = app(VendorContext::class);
        $key = $context->asPlatform(fn () => AgentApiKey::query()
            ->where('digest', hash('sha256', $secret))->whereNull('revoked_at')->first());
        abort_unless($key, 401);
        $limit = 'voice-key:'.$key->id;
        abort_if(RateLimiter::tooManyAttempts($limit, 60), 429);
        RateLimiter::hit($limit, 60);

        return $context->run($key->vendor, function () use ($request, $next, $key) {
            if (! $request->routeIs('agent.end')) {
                abort_unless($key->vendor->status->allowsSignIn()
                    && $key->vendor->subscription?->plan?->hasFeature(PlanFeature::AiVoice)
                    && VendorSetting::current()->voice_enabled, 403);
            }
            $request->attributes->set('agent_key', $key);
            try {
                $response = $next($request);
            } finally {
                \Illuminate\Support\Facades\DB::table('agent_activity')->insert([
                    'vendor_id' => $key->vendor_id,
                    'key_id' => $key->id,
                    'action' => $request->route()->getName(),
                    'status' => isset($response) ? $response->getStatusCode() : 500,
                    'created_at' => now(),
                ]);
            }
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        });
    }
}
