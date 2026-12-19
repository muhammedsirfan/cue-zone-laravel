<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\ResetCustomerPasswordRequest;
use App\Support\Api\CustomerPasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The web page a customer lands on from the reset email. A phone opens it in a
 * browser, so it is a plain server-rendered form rather than an Inertia page.
 */
final class CustomerPasswordResetPageController extends Controller
{
    public function show(Request $request, string $token): View
    {
        return view('customer.reset-password', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    public function store(ResetCustomerPasswordRequest $request, CustomerPasswordReset $passwords): RedirectResponse
    {
        $passwords->reset($request->only(['token', 'email', 'password', 'password_confirmation']));

        return to_route('customer.password.reset', ['token' => $request->string('token')->toString()])
            ->with('status', 'Your password has been reset. You can now sign in from the app.');
    }
}
