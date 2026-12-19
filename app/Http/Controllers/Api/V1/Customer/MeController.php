<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\ErasureRequestStatusEnum;
use App\Enums\FoundationApiError;
use App\Enums\StatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\DeleteCustomerRequest;
use App\Http\Requests\Api\Customer\UpdateCustomerPasswordRequest;
use App\Http\Requests\Api\Customer\UpdateCustomerProfileRequest;
use App\Http\Resources\Customer\CustomerErasureRequestResource;
use App\Http\Resources\Customer\CustomerResource;
use App\Models\CustomerErasureRequest;
use App\Support\Api\ApiException;
use App\Support\Api\CurrentCustomer;
use App\Support\Audit\SecurityAudit;
use App\Support\Privacy\CustomerEraser;
use App\Support\Privacy\ErasureRefusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The signed-in customer's own account. Self-scoped throughout: there is no way
 * to address anyone else, so no policy check is needed.
 */
final class MeController extends Controller
{
    public function show(Request $request): CustomerResource
    {
        return CustomerResource::make(CurrentCustomer::of($request));
    }

    public function update(UpdateCustomerProfileRequest $request): CustomerResource
    {
        $customer = CurrentCustomer::of($request);

        $customer->fill($request->safe()->except('current_password'));

        // A new address is unproven until it is verified again.
        if ($customer->isDirty('email')) {
            $customer->email_verified_at = null;
        }

        $customer->save();

        return CustomerResource::make($customer);
    }

    public function updatePassword(UpdateCustomerPasswordRequest $request): Response
    {
        $customer = CurrentCustomer::of($request);

        $customer->forceFill(['password' => $request->string('password')->toString()])->save();

        // Other devices signed in with the old password are signed out; this one
        // stays, so the person is not thrown out of the app they just used.
        $others = $customer->tokens();
        $current = $customer->currentAccessToken();

        if ($current instanceof PersonalAccessToken) {
            $others->whereKeyNot($current->getKey());
        }

        $others->delete();

        return response()->noContent();
    }

    /**
     * Ask to be erased. Request only: the account is disabled and every token
     * revoked at once, so the person is out, but the data stays until an operator
     * runs `customers:erase` (retention duties can override erasure).
     *
     * The password goes in the JSON body. A `?password=` query is still read for
     * builds already shipped, but it lands in access logs and is deprecated.
     */
    public function destroy(DeleteCustomerRequest $request, CustomerEraser $eraser): JsonResponse
    {
        $customer = CurrentCustomer::of($request);

        // Before the account is disabled: a blocked customer keeps using the app.
        $refusals = $eraser->refusals($customer);

        if ($refusals !== []) {
            throw ApiException::of(FoundationApiError::DeletionBlocked, [
                'reasons' => array_map(static fn (ErasureRefusal $refusal): array => $refusal->toArray(), $refusals),
            ]);
        }

        $erasure = DB::transaction(function () use ($customer): CustomerErasureRequest {
            $customer->forceFill(['status' => StatusEnum::Disabled->value])->save();
            $customer->tokens()->delete();

            return CustomerErasureRequest::query()->create([
                'customer_id' => $customer->getKey(),
                'status' => ErasureRequestStatusEnum::Pending,
                'requested_at' => now(),
            ]);
        });

        SecurityAudit::record('customer.erasure_requested', $customer);

        return CustomerErasureRequestResource::make($erasure)->response()->setStatusCode(202);
    }
}
