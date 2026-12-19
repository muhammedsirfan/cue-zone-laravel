<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\ForgotCustomerPasswordRequest;
use App\Http\Requests\Api\Customer\ResetCustomerPasswordRequest;
use App\Http\Resources\Customer\MessageResource;
use App\Support\Api\CustomerPasswordReset;
use Illuminate\Http\JsonResponse;

/**
 * Password recovery for customers who are signed out.
 */
final class PasswordController extends Controller
{
    public function forgot(ForgotCustomerPasswordRequest $request, CustomerPasswordReset $passwords): JsonResponse
    {
        $passwords->sendLink($request->string('email')->toString());

        return MessageResource::make(__('If that email address is registered, a password reset link is on its way.'))
            ->response();
    }

    public function reset(ResetCustomerPasswordRequest $request, CustomerPasswordReset $passwords): JsonResponse
    {
        $passwords->reset($request->only(['token', 'email', 'password', 'password_confirmation']));

        return MessageResource::make(__('Your password has been reset. You can now sign in.'))->response();
    }
}
