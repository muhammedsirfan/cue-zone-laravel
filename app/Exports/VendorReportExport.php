<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;

/** A shop's report as a workbook: one sheet per table on the Reports page. */
final readonly class VendorReportExport implements Export, WithMultipleSheets
{
    /**
     * @param  array{totals: array<string, mixed>, series: list<array<string, mixed>>, technicians: list<array<string, mixed>>, serviceTypes: list<array<string, mixed>>}  $report
     */
    public function __construct(private array $report) {}

    /**
     * @return list<object>
     */
    public function sheets(): array
    {
        $currency = $this->report['totals']['currency'];
        $totals = $this->report['totals'];

        return [
            $this->sheet('Summary', ['Measure', 'Value'], [
                ['Tickets received', $totals['received']],
                ['Tickets delivered', $totals['delivered']],
                ['Tickets cancelled', $totals['cancelled']],
                ["Revenue ({$currency})", $totals['revenue']],
                ['Average turnaround (days)', $totals['turnaroundDays'] ?? '—'],
            ]),
            $this->sheet('By period', ['Period', 'Received', 'Delivered', "Revenue ({$currency})"], $this->report['series']),
            $this->sheet('By technician', ['Technician', 'Received', 'Delivered', "Revenue ({$currency})"], $this->report['technicians']),
            $this->sheet('By service type', ['Service type', 'Received', 'Delivered', "Revenue ({$currency})"], $this->report['serviceTypes']),
        ];
    }

    /**
     * @param  list<string>  $headings
     * @param  list<array<array-key, mixed>>  $rows
     */
    private function sheet(string $title, array $headings, array $rows): object
    {
        return new readonly class($title, $headings, array_map(array_values(...), $rows)) implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
        {
            /**
             * @param  list<string>  $headings
             * @param  list<list<mixed>>  $rows
             */
            public function __construct(private string $title, private array $headings, private array $rows) {}

            /** @return list<list<mixed>> */
            public function array(): array
            {
                return $this->rows;
            }

            /** @return list<string> */
            public function headings(): array
            {
                return $this->headings;
            }

            public function title(): string
            {
                return $this->title;
            }
        };
    }
}
