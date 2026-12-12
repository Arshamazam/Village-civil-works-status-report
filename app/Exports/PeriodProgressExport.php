<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Multi-day weekly/monthly progress report: one row per site per report date in the
 * selected period, in the same column shape as the daily data sheet so nothing is
 * summarised away.
 */
class PeriodProgressExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    public function __construct(protected Collection $rows) {}

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return [
            'Report Date',
            'Site Code',
            'Village Name',
            'Tehsil',
            'Package',
            'Phase',
            'Priority',
            'Contractor',
            'Day Status',
            'Status Description',
            'Physical Progress (%)',
            'Labour Count',
            'Machinery Units',
            'Idle Days',
            'Blocker Category',
            'Idle Reason Code',
            'Expected Completion Date',
            'Remarks / Required Action',
        ];
    }

    public function map($row): array
    {
        $dayStatus = strtoupper((string) ($row['day_status'] ?? 'UNKNOWN'));
        $progress = isset($row['physical_progress']) ? ((string) $row['physical_progress'].'%') : '0%';

        return [
            $row['report_date'] ?? '',
            $row['site_code'] ?? '',
            $row['village'] ?? '',
            $row['tehsil'] ?? '',
            $row['package'] ?? '—',
            $row['phase_abbr'] ?? '',
            $row['group_name'] ?? $row['priority_code'] ?? '',
            $row['contractor'] ?? 'Unassigned',
            $dayStatus,
            $row['status_label'] ?? '',
            $progress,
            $row['labour'] ?? 0,
            $row['machinery'] ?? 0,
            $row['idle_days'] ?? 0,
            $row['top_level_reason'] ?? '',
            $row['reason_code'] ?? '',
            $row['expected_completion_date'] ?? '',
            $row['remarks'] ?? '',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '15803D'],
                ],
            ],
        ];
    }
}
