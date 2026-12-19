<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MarkPaidRequest;
use App\Models\Subscription;
use App\Models\Vendor;
use App\Support\Billing\Billing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** "Mark as paid": the Super Admin records a payment made outside the platform (SRS FR-PL-4). */
final class VendorPaymentController extends Controller
{
    public function store(MarkPaidRequest $request, Vendor $vendor): RedirectResponse
    {
        Gate::authorize('update', $vendor);

        $subscription = $vendor->subscription;
        abort_unless($subscription instanceof Subscription, 404);

        $payment = Billing::markPaid($subscription, [
            'amount' => (string) $request->validated('amount'),
            'paid_on' => $request->validated('paid_on'),
            'method' => $request->validated('method'),
            'reference' => $request->validated('reference'),
            'notes' => $request->validated('notes'),
        ], $request->user());

        Toast::success("Payment recorded (receipt {$payment->receipt_number}). Next due date: {$subscription->refresh()->renews_on->format('j M Y')}.");

        return to_route('admin.vendors.show', $vendor);
    }
}
