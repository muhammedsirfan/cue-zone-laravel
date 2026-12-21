<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\PlanFeature;
use App\Exports\VendorReportExport;
use App\Http\Controllers\Controller;
use App\Models\Vendor;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\TicketStats;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The shop's tickets and revenue over a period, for plans that include Reports. */
final class ReportController extends Controller
{
    public function index(Request $request, VendorContext $context): Response
    {
        $vendor = $this->vendor($context);
        [$from, $to, $group] = $this->period($request, $vendor);
        $included = $this->included($vendor);

        return Inertia::render('vendor/reports/index', [
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'group' => $group],
            'included' => $included,
            'report' => $included ? Inertia::defer(fn (): array => new TicketStats($vendor)->report($from, $to, $group)) : null,
        ]);
    }

    public function export(Request $request, VendorContext $context): BinaryFileResponse|\Illuminate\View\View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $vendor = $this->vendor($context);
        abort_unless($this->included($vendor), 403, 'Your plan does not include reports.');
        [$from, $to, $group] = $this->period($request, $vendor);

        $report = new TicketStats($vendor)->report($from, $to, $group);
        if ($request->query('format') === 'print') {
            return view('service-report', compact('vendor', 'report', 'from', 'to'));
        }
        if ($request->query('format') === 'csv') {
            return response()->streamDownload(function () use ($report): void {
                $stream = fopen('php://output', 'w');
                fputcsv($stream, ['Period', 'Received', 'Delivered', 'Revenue', 'Currency'], escape: '');
                foreach ($report['series'] as $row) {
                    fputcsv($stream, [...array_values($row), $report['totals']['currency']], escape: '');
                }
                fclose($stream);
            }, 'service-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return Excel::download(
            new VendorReportExport($report),
            "report-{$from->toDateString()}-to-{$to->toDateString()}.xlsx",
        );
    }

    private function vendor(VendorContext $context): Vendor
    {
        return $context->vendor() ?? abort(404);
    }

    private function included(Vendor $vendor): bool
    {
        return $vendor->subscription?->plan?->hasFeature(PlanFeature::Reports) === true;
    }

    /**
     * This month by default, at most two years at once.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    private function period(Request $request, Vendor $vendor): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group' => ['nullable', 'in:day,month'],
        ]);

        $today = CarbonImmutable::now($vendor->timezone)->startOfDay();
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : CarbonImmutable::parse($today->toDateString());
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : $to->startOfMonth();
        $from = $from->max($to->subYears(2));

        return [$from, $to, $data['group'] ?? ($from->diffInDays($to) > 62 ? 'month' : 'day')];
    }
}
