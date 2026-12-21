<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\FoundationEntity;
use App\Enums\VendorPermission;
use App\Support\Tenancy\VendorAccess;
use App\Helpers\GateHelper;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\TicketStats;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function index(Request $request, VendorContext $context): Response
    {
        GateHelper::access(FoundationEntity::Dashboard);

        // The Super Admin may open any panel, but has no vendor of their own.
        $vendor = $context->vendor();

        return Inertia::render('vendor/dashboard/index', [
            'vendor' => $vendor instanceof \App\Models\Vendor ? [
                'name' => $vendor->name,
                'status' => $vendor->status->label(),
                'country' => $vendor->country_code,
                'currency' => $vendor->currency,
                'timezone' => $vendor->timezone,
            ] : null,
            'tools' => (object) array_filter([
                'Scan label' => $vendor && VendorAccess::scope($request->user(), VendorPermission::TicketsView) !== \App\Enums\AccessScope::None ? route('vendor.scan') : null,
                'Bookings' => $vendor && VendorAccess::allows($request->user(), VendorPermission::Bookings) ? route('vendor.bookings.index') : null,
                'Shop setup' => $vendor && $request->user()->can('manage.vendor-setup') ? route('vendor.welcome') : null,
            ]),
            'userName' => $request->user()?->name,
            'stats' => $vendor instanceof \App\Models\Vendor
                ? Inertia::defer(fn (): array => new TicketStats($vendor, $request->user())->dashboard())
                : null,
        ]);
    }
}
