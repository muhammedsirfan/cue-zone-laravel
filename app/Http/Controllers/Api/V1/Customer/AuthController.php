<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetApiLocale;
use App\Http\Requests\Api\Customer\CustomerLoginRequest;
use App\Http\Resources\Customer\CustomerSessionResource;
use App\Http\Resources\Customer\CustomerTokenResource;
use App\Support\Api\CurrentCustomer;
use App\Support\Api\OpaqueTokenId;
use App\Support\Audit\SecurityAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Customer sign-in and token lifecycle.
 *
 * Tokens are issued with ability `customer` and named after the device, so the
 * token list can tell the person which phone is which.
 */
final class AuthController extends Controller
{
    public function login(CustomerLoginRequest $request): JsonResponse
    {
        $customer = $request->validateCredentials();

        $locale = SetApiLocale::negotiate($request);

        if ($locale !== null && $customer->locale !== $locale) {
            $customer->update(['locale' => $locale]);
        }

        $deviceName = $request->string('device_name')->toString();
        $token = $customer->createToken($deviceName, ['customer']);

        SecurityAudit::record('customer.login', $customer, ['device_name' => $deviceName]);

        return CustomerSessionResource::make(['token' => $token->plainTextToken, 'customer' => $customer])
            ->response();
    }

    public function logout(Request $request): Response
    {
        $token = CurrentCustomer::of($request)->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    public function logoutAll(Request $request): Response
    {
        CurrentCustomer::of($request)->tokens()->delete();

        return response()->noContent();
    }

    public function tokens(Request $request): AnonymousResourceCollection
    {
        return CustomerTokenResource::collection(
            CurrentCustomer::of($request)->tokens()->latest()->get(),
        );
    }

    public function revokeToken(Request $request, string $tokenId): Response
    {
        $token = OpaqueTokenId::resolve(CurrentCustomer::of($request), $tokenId);

        if (! $token instanceof PersonalAccessToken) {
            abort(404);
        }

        $token->delete();

        return response()->noContent();
    }
}
