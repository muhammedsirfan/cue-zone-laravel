<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\ProjectRole;
use App\Enums\VendorPermission;
use App\Models\CustomerInvoice;
use App\Models\Ticket;
use App\Models\VendorSetting;
use App\Support\Tenancy\VendorAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class CustomerInvoiceController
{
    public function index(Request $request, Ticket $ticket): View
    {
        $user = $request->user();
        VendorAccess::authorize($user, VendorPermission::TicketsView, $ticket);
        $invoices = CustomerInvoice::query()->where('ticket_id', $ticket->id)->latest('id')->get();
        $settings = VendorSetting::current();
        $estimate = $ticket->currentApproval()?->decision === 'rejected' ? null : $ticket->currentEstimate();

        return view('customer-invoices', [
            'ticket' => $ticket,
            'settings' => $settings,
            'invoices' => $invoices,
            'admin' => $user->hasRole(ProjectRole::VendorAdmin->value),
            'canIssue' => $settings->invoices_enabled && ! $invoices->contains('active', true)
                && VendorAccess::allows($user, VendorPermission::InvoiceIssue, $ticket),
            'lines' => $estimate?->lines->toArray() ?? [],
        ]);
    }

    public function settings(Request $request, Ticket $ticket): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        abort_unless($request->user()->hasRole(ProjectRole::VendorAdmin->value), 403);
        $request->validate(['enabled' => ['required', 'boolean']]);
        $settings = VendorSetting::current();
        $settings->invoices_enabled = $request->boolean('enabled');
        $settings->save();

        return to_route('vendor.tickets.invoices.index', $ticket);
    }

    public function store(Request $request, Ticket $ticket): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        VendorAccess::authorize($request->user(), VendorPermission::InvoiceIssue, $ticket);
        $data = $request->validate([
            'customer' => ['required', 'string', 'max:200'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*' => ['array:description,quantity,unit_price'],
            'lines.*.description' => ['required', 'string', 'max:200'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,5}(\.\d{1,2})?$/'],
            'lines.*.unit_price' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
        ]);

        $invoice = DB::transaction(function () use ($ticket, $data, $request): CustomerInvoice {
            // Serialize numbering across all tickets for this shop.
            $settings = VendorSetting::query()->lockForUpdate()->firstOrFail();
            abort_unless($settings->invoices_enabled, 403);
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $locked);
            if (CustomerInvoice::query()->where('ticket_id', $ticket->id)->where('active', true)->exists()) {
                throw ValidationException::withMessages(['lines' => 'This ticket already has an issued invoice.']);
            }

            $vendor = $locked->vendor;
            $sequence = \App\Support\Tenancy\VendorSequence::next('invoice');
            $lines = [];
            $subtotal = 0;
            foreach ($data['lines'] as $line) {
                $price = (int) round((float) $line['unit_price'] * 100);
                $quantity = (int) round((float) $line['quantity'] * 100);
                $amount = intdiv($price * $quantity + 50, 100);
                $subtotal += $amount;
                $lines[] = [
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'price' => self::decimal($price),
                    'amount' => self::decimal($amount),
                ];
            }
            $rate = (int) round((float) $settings->tax_percent * 100);
            $tax = intdiv($subtotal, 10000) * $rate + intdiv(($subtotal % 10000) * $rate + 5000, 10000);

            $invoice = new CustomerInvoice();
            $invoice->ticket_id = $locked->id;
            $invoice->sequence = $sequence;
            $invoice->number = sprintf('INV-%04d', $sequence);
            $invoice->issued_by = $request->user()->id;
            $invoice->total = self::decimal($subtotal + $tax);
            $invoice->document = [
                'seller' => $settings->display_name ?: $vendor->name,
                'phone' => $settings->phone ?: $vendor->phone,
                'address' => $settings->address ?: $vendor->address,
                'tax_number' => $settings->tax_number,
                'currency' => $vendor->currency,
                'ticket' => $locked->number,
                'customer' => $data['customer'],
                'lines' => $lines,
                'subtotal' => self::decimal($subtotal),
                'rate' => $settings->tax_percent,
                'tax' => self::decimal($tax),
            ];
            $invoice->save();

            return $invoice;
        }, 3);

        return to_route('vendor.tickets.invoices.show', [$ticket, $invoice->id]);
    }

    public function show(Request $request, Ticket $ticket, int $id): View
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        $invoice = CustomerInvoice::query()->where('ticket_id', $ticket->id)->findOrFail($id);

        return view('customer-invoice', [
            'ticket' => $ticket,
            'invoice' => $invoice,
            'doc' => $invoice->document,
            'canCancel' => $invoice->active && VendorAccess::allows($request->user(), VendorPermission::InvoiceCancel, $ticket),
        ]);
    }

    public function cancel(Request $request, Ticket $ticket, int $id): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        VendorAccess::authorize($request->user(), VendorPermission::InvoiceCancel, $ticket);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        DB::transaction(function () use ($ticket, $id, $request, $data): void {
            $invoice = CustomerInvoice::query()->where('ticket_id', $ticket->id)->lockForUpdate()->findOrFail($id);
            abort_unless($invoice->active, 409);
            $invoice->active = null;
            $invoice->cancelled_at = now();
            $invoice->cancelled_by = $request->user()->id;
            $invoice->reason = $data['reason'];
            $invoice->save();
        });

        return to_route('vendor.tickets.invoices.index', $ticket);
    }

    private static function decimal(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
