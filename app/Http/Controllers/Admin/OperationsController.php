<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Contracts\VoiceAgentDriver;
use App\Enums\VendorStatus;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Vendor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class OperationsController
{
    public function billing(Request $request): View
    {
        $filter = $request->query('filter', 'all');
        $subscriptions = Subscription::query()->with(['vendor', 'plan']);
        match ($filter) {
            'due' => $subscriptions->whereHas('vendor', fn ($query) => $query->whereIn('status', ['due_soon', 'overdue'])),
            'trials' => $subscriptions->whereDate('trial_ends_on', '>=', today())->whereHas('vendor', fn ($query) => $query->whereIn('status', [VendorStatus::Trial->value, VendorStatus::DueSoon->value])),
            'all' => null,
            default => abort(404),
        };

        return view('operations', [
            'section' => 'Billing',
            'mrr' => Subscription::query()->whereHas('vendor', fn ($query) => $query->whereIn('status', ['active', 'due_soon']))
                ->where(fn ($query) => $query->whereNull('trial_ends_on')->orWhereDate('trial_ends_on', '<', today()))
                ->selectRaw('currency, SUM(monthly_amount) AS amount')->groupBy('currency')->pluck('amount', 'currency'),
            'rows' => $subscriptions->orderBy('renews_on')->paginate(25)->withQueryString(),
            'payments' => SubscriptionPayment::query()->with('vendor')->latest('paid_on')->latest('id')->limit(20)->get(),
        ]);
    }

    public function activity(): View
    {
        return view('activity', [
            'back' => route('admin.billing'),
            'rows' => DB::table('audits')->whereIn('auditable_type', [
                (new Vendor)->getMorphClass(), (new Subscription)->getMorphClass(), (new SubscriptionPayment)->getMorphClass(),
            ])->orderByDesc('id')->paginate(40, ['event', 'auditable_type', 'auditable_id', 'created_at', 'user_id']),
        ]);
    }

    public function issues(Request $request): View
    {
        $issues = DB::table('platform_issues')->orderByDesc('id');
        if (! $request->boolean('history')) {
            $issues->whereNull('resolved_at');
        }

        return view('operations', ['section' => 'Issues', 'rows' => $issues->paginate(30)->withQueryString()]);
    }

    public function resolve(Request $request, int $id): RedirectResponse
    {
        $changed = DB::table('platform_issues')->where('id', $id)->whereNull('resolved_at')
            ->update(['resolved_at' => now(), 'resolved_by' => $request->user()->id]);
        abort_unless($changed, 404);

        return to_route('admin.issues');
    }

    public function report(Request $request): JsonResponse
    {
        // Accept short identifiers only. Never persist browser URLs, tokens or stack traces.
        $identifier = ['required', 'string', 'max:80', 'regex:/^[a-zA-Z0-9_.-]+$/'];
        $data = $request->validate(['component' => $identifier, 'code' => $identifier]);
        DB::table('platform_issues')->insert([
            ...$data,
            'vendor_id' => $request->user()?->vendor_id,
            'created_at' => now(),
        ]);

        return response()->json(['received' => true], 201);
    }

    public function voice(): View
    {
        $vendors = Vendor::query()->with('subscription.plan')->orderBy('name')->paginate(25);

        return view('operations', [
            'section' => 'Voice',
            'rows' => $vendors->through(fn ($vendor) => [
                'name' => $vendor->name,
                ...\App\Support\Billing\UsageSummary::forVendor($vendor),
            ]),
        ]);
    }

    public function system(VoiceAgentDriver $driver): View
    {
        return view('operations', [
            'section' => 'System',
            'services' => [
                'Laravel' => app()->version(),
                'PHP' => PHP_VERSION,
                'Database' => DB::connection()->getDriverName(),
                'Queue' => config('queue.default'),
                'Mail transport' => config('mail.default'),
                'Cache' => config('cache.default'),
                'Voice driver' => $driver->name(),
                'Voice available' => $driver->isAvailable() ? 'Yes' : 'No',
            ],
        ]);
    }
}
