<?php

namespace App\Services;

use App\Models\Pile;
use App\Support\ReportValueBinder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AmrExportService
{
    /**
     * Generate a one-page PDF for a single AMR computation breakdown.
     *
     * @param  array<string, mixed>  $group
     */
    public function exportBreakdownPdf(array $group): Response
    {
        $pdf = Pdf::loadView('reports.pdf.amr-breakdown', [
            'group' => $group,
            'generatedAt' => now()->format('F d, Y h:i A'),
            'logoDataUri' => 'data:image/webp;base64,'.base64_encode(
                (string) file_get_contents(public_path('new-nfa-logo.webp')),
            ),
        ]);

        $pdf->setPaper('a4', 'portrait');
        $pdf->setOption('isRemoteEnabled', false);

        $recordId = $group['records']->first()?->id ?? 'report';

        return $pdf->download('AMR_Breakdown_'.$recordId.'_'.now()->format('Y-m-d_His').'.pdf');
    }

    /**
     * Generate and stream an Excel (.xlsx) file for the AMR report.
     *
     * @param  Collection<int, mixed>  $recordGroups
     * @param  array{branch?: ?string, warehouse?: ?string, gmr_status?: ?string}  $filters
     * @param  list<string>|null  $visibleColumns
     */
    public function exportExcel(Collection $recordGroups, array $filters = [], ?array $visibleColumns = null): StreamedResponse
    {
        $spreadsheet = (new Spreadsheet)->setValueBinder(new ReportValueBinder);
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('AMR Report');
        $showRemarks = ($filters['gmr_status'] ?? null) === 'Pending';
        $lastColumn = $showRemarks ? 'T' : 'S';
        $showTrials = $visibleColumns === null || array_intersect(['trial', 'palay_input', 'rice_recovery', 'recovery_rate'], $visibleColumns) !== [];

        // Table headers on row 5
        $headers = [
            'A' => ['no', 'No.'],
            'B' => ['branch', 'Branch'],
            'C' => ['warehouse', 'Warehouse'],
            'D' => ['pile_number', 'Pile No.'],
            'E' => ['variety', 'Variety'],
            'F' => ['purity', 'Purity (%)'],
            'G' => ['mc', 'MC (%)'],
            'H' => ['quality', 'Quality'],
            'I' => ['aged_months', 'Aged (mos)'],
            'J' => ['volume_bags', 'Volume Before Test Milling (50kg bags)'],
            'K' => ['volume_bags', 'Volume After Test Milling (50kg bags)'],
            'L' => ['rice_miller', 'Rice Miller'],
            'M' => ['trial', 'Trial'],
            'N' => ['palay_input', 'Palay In (kg)'],
            'O' => ['rice_recovery', 'Rice Rec (kg)'],
            'P' => ['recovery_rate', 'Rec Rate (%)'],
            'Q' => ['mean', 'Mean (%)'],
            'R' => ['amr_rate', 'AMR (%)'],
            'S' => ['status', 'Status'],
        ];

        if ($showRemarks) {
            $headers[$lastColumn] = [null, 'Remarks'];
            $sheet->getColumnDimension($lastColumn)->setWidth(64);
        }

        foreach ($headers as $col => [, $header]) {
            $sheet->setCellValue($col.'5', $header);
        }

        $headerStyle = [
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 9,
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '064E3B'],
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '033426'],
                ],
            ],
        ];

        $sheet->getStyle("A5:{$lastColumn}5")->applyFromArray($headerStyle);
        $sheet->getRowDimension(5)->setRowHeight(28);

        $row = 6;
        $pmrCalcService = app(PmrCalculationService::class);
        $amrCalcService = app(AmrCalculationService::class);

        if ($visibleColumns === [] && ! $showRemarks) {
            $recordGroups = collect();
        }

        foreach ($recordGroups as $index => $group) {
            $groupIndex = $index + 1;
            $records = is_array($group) || $group instanceof \ArrayAccess ? $group['records'] : $group;
            $calculation = is_array($group) || $group instanceof \ArrayAccess ? ($group['calculation'] ?? null) : null;
            if (! $calculation) {
                $calculation = $amrCalcService->calculateForGroup($records);
            }
            $trialRecords = $records->keyBy('trial_number');
            $firstRecord = $records->first();
            $pile = is_array($group) || $group instanceof \ArrayAccess ? ($group['pile'] ?? $firstRecord?->pile) : $firstRecord?->pile;
            $warehouseName = is_array($group) || $group instanceof \ArrayAccess ? ($group['warehouse_name'] ?? $pile?->warehouse?->name ?? $firstRecord?->warehouse_name ?? '—') : ($firstRecord?->warehouse_name ?? $pile?->warehouse?->name ?? '—');
            $branchName = is_array($group) || $group instanceof \ArrayAccess ? ($group['branch_name'] ?? $pile?->warehouse?->branch?->name ?? $firstRecord?->pile?->warehouse?->branch?->name ?? '—') : ($pile?->warehouse?->branch?->name ?? $firstRecord?->pile?->warehouse?->branch?->name ?? '—');
            $pileNumber = is_array($group) || $group instanceof \ArrayAccess ? ($group['pile_number'] ?? $pile?->pile_number ?? $pile?->number ?? $firstRecord?->pile_number ?? '—') : ($pile?->pile_number ?? $pile?->number ?? $firstRecord?->pile_number ?? '—');
            $variety = is_array($group) || $group instanceof \ArrayAccess ? ($group['variety'] ?? $pile?->variety ?? $firstRecord?->variety ?? '—') : ($pile?->variety ?? $firstRecord?->variety ?? '—');
            $purity = is_array($group) || $group instanceof \ArrayAccess ? ($group['purity'] ?? $pile?->purity ?? $firstRecord?->purity) : ($pile?->purity ?? $firstRecord?->purity);
            $mc = is_array($group) || $group instanceof \ArrayAccess ? ($group['mc'] ?? $pile?->mc ?? $firstRecord?->mc) : ($pile?->mc ?? $firstRecord?->mc);
            $quality = is_array($group) || $group instanceof \ArrayAccess ? ($group['quality'] ?? $pile?->quality ?? $firstRecord?->quality ?? '') : ($pile?->quality ?? $firstRecord?->quality ?? '');
            $agedMonths = is_array($group) || $group instanceof \ArrayAccess ? ($group['aged_months'] ?? $pile?->aged_months ?? $firstRecord?->aged_months ?? 0) : ($pile?->aged_months ?? $firstRecord?->aged_months ?? 0);
            $volumeKg = is_array($group) || $group instanceof \ArrayAccess ? ($group['volume_kg'] ?? $pile?->volume_kg ?? $firstRecord?->volume_kg ?? 0) : ($pile?->volume_kg ?? $firstRecord?->volume_kg ?? 0);
            $testMillingVolumeKg = is_array($group) || $group instanceof \ArrayAccess
                ? ($group['test_milling_volume_kg'] ?? $pile?->test_milling_volume_kg ?? $firstRecord?->test_milling_volume_kg)
                : ($pile?->test_milling_volume_kg ?? $firstRecord?->test_milling_volume_kg);
            $volumeAfterTestMillingBags = Pile::calculateVolumeAfterTestMillingBags(
                $volumeKg,
                $testMillingVolumeKg,
            );
            $riceMillers = is_array($group) || $group instanceof \ArrayAccess ? ($group['rice_millers'] ?? $firstRecord?->rice_millers ?? '—') : ($firstRecord?->rice_millers ?? '—');
            $validRecoveries = $records->map(fn ($r) => (float) $r->milling_recovery_percentage)->filter(fn ($val) => $val > 0);
            $mean = $validRecoveries->isNotEmpty() ? $validRecoveries->avg() : null;
            $amrRateValue = $calculation->amrRate ?? $mean;
            $pmrRateValue = is_array($group) || $group instanceof \ArrayAccess ? ($group['pmr_rate'] ?? null) : null;

            $reestablishment = $pmrCalcService->evaluateReestablishment($pmrRateValue, $amrRateValue);
            $isAmrLowerThan60 = $amrRateValue !== null && $amrRateValue <= 60.0;
            $isPmrLowerThanAmr = $reestablishment['is_pmr_below_amr'];
            $isAmrDivergent = $reestablishment['is_amr_divergent_from_pmr'];

            $isMri = $calculation->isMriEstablished();
            $isLowVolEligible = ($volumeKg > 0 && (float) $volumeKg <= 50000);
            $isSingleRow = $isMri || ($records->isEmpty() && $isLowVolEligible);
            $numRows = $isSingleRow ? 1 : 3;

            if ($showRemarks) {
                $statusText = 'Pending';
            } elseif ($records->isEmpty()) {
                $statusText = $isLowVolEligible ? 'Pending MRI' : 'Pending (0/3)';
            } elseif (! $isMri && $records->count() < 3 && $amrRateValue === null) {
                $statusText = $records->count().'/3 trials';
            } elseif ($isAmrLowerThan60) {
                $statusText = 'AMR ≤ 60%';
            } elseif ($isPmrLowerThanAmr) {
                $statusText = 'PMR < AMR';
            } elseif ($isAmrDivergent) {
                $statusText = 'Divergent';
            } elseif ($calculation->isValid) {
                $statusText = $isMri ? 'Recommended (MRI)' : 'Recommended';
            } elseif ($calculation->isInvalidOutliers()) {
                $statusText = 'Invalid Outliers';
            } else {
                $statusText = 'Incomplete';
            }

            $numRows = $showTrials ? $numRows : 1;
            $startRow = $row;
            $endRow = $row + ($numRows - 1);

            // Merge pile-level columns across trial rows.
            if ($startRow !== $endRow) {
                foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'Q', 'R', 'S'] as $mergeCol) {
                    $sheet->mergeCells("{$mergeCol}{$startRow}:{$mergeCol}{$endRow}");
                }
            }

            // Set pile-level values
            $sheet->setCellValue("A{$startRow}", $groupIndex);
            $sheet->setCellValue("B{$startRow}", $branchName);
            $sheet->setCellValue("C{$startRow}", $warehouseName);
            $sheet->setCellValue("D{$startRow}", $pileNumber);
            $sheet->setCellValue("E{$startRow}", $variety);
            $sheet->setCellValue("F{$startRow}", $purity !== null ? (float) $purity : '—');
            $sheet->setCellValue("G{$startRow}", $mc !== null ? (float) $mc : '—');
            $sheet->setCellValue("H{$startRow}", strtoupper(str_replace('_', ' ', $quality ?: '—')));
            $sheet->setCellValue("I{$startRow}", (float) $agedMonths);
            $sheet->setCellValue("J{$startRow}", round((float) $volumeKg / 50, 3));
            $sheet->setCellValue("K{$startRow}", $volumeAfterTestMillingBags ?? '—');
            $sheet->setCellValue("L{$startRow}", $riceMillers);

            $sheet->setCellValue("Q{$startRow}", $isMri && $amrRateValue !== null ? round($amrRateValue, 2) : ($mean !== null ? round($mean, 2) : '—'));
            $sheet->setCellValue("R{$startRow}", $amrRateValue !== null ? round($amrRateValue, 2) : '—');
            $sheet->setCellValue("S{$startRow}", $statusText);

            if ($showRemarks) {
                $remarks = implode("\n", PendingMillingRemarks::forCalculation($calculation, $reestablishment['reasons'], $records->isEmpty() && $isLowVolEligible));
                $remarksCell = "{$lastColumn}{$startRow}";
                if ($startRow !== $endRow) {
                    $sheet->mergeCells("{$remarksCell}:{$lastColumn}{$endRow}");
                }
                $sheet->setCellValue($remarksCell, $remarks);
                $sheet->getStyle($remarksCell)->getAlignment()->setWrapText(true);

                $lines = substr_count(wordwrap($remarks, 52), "\n") + 1;
                $sheet->getRowDimension($startRow)->setRowHeight(15 * max(1, $lines - ($endRow - $startRow)));
            }

            if ($isMri) {
                $rec = $records->first();
                $sheet->setCellValue("M{$startRow}", 'C.3.10 (MRI)');
                $sheet->setCellValue("N{$startRow}", 'Exempt');
                $sheet->setCellValue("O{$startRow}", 'Exempt');
                $sheet->setCellValue("P{$startRow}", $rec && $rec->milling_recovery !== null ? round((float) $rec->milling_recovery, 2) : '—');
            } elseif ($isSingleRow && $records->isEmpty()) {
                $sheet->setCellValue("M{$startRow}", 'Exempt / MRI');
                $sheet->setCellValue("N{$startRow}", '—');
                $sheet->setCellValue("O{$startRow}", '—');
                $sheet->setCellValue("P{$startRow}", '—');
            } else {
                // Per trial rows
                for ($trial = 1; $trial <= 3; $trial++) {
                    $currentRow = $startRow + ($trial - 1);
                    $rec = $trialRecords->get($trial);

                    $sheet->setCellValue("M{$currentRow}", "Trial {$trial}");
                    $sheet->setCellValue("N{$currentRow}", $rec && $rec->palay_input_kg !== null ? round((float) $rec->palay_input_kg, 2) : '—');
                    $sheet->setCellValue("O{$currentRow}", $rec && $rec->rice_recovery_kg !== null ? round((float) $rec->rice_recovery_kg, 2) : '—');
                    $sheet->setCellValue("P{$currentRow}", $rec && $rec->milling_recovery_percentage > 0 ? round($rec->milling_recovery_percentage, 2) : '—');
                }
            }

            // Apply formatting for the rows
            $groupRange = "A{$startRow}:{$lastColumn}{$endRow}";
            $sheet->getStyle($groupRange)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("A{$startRow}:A{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D{$startRow}:D{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$startRow}:G{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("H{$startRow}:I{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("J{$startRow}:K{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("M{$startRow}:M{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("N{$startRow}:O{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("P{$startRow}:R{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("S{$startRow}:S{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            // Explicit 0.00 number format for numeric rates (ensuring pure numbers with no % symbol)
            $sheet->getStyle("F{$startRow}:G{$endRow}")->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle("J{$startRow}:K{$endRow}")->getNumberFormat()->setFormatCode('#,##0.000');
            $sheet->getStyle("N{$startRow}:O{$endRow}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("P{$startRow}:R{$endRow}")->getNumberFormat()->setFormatCode('0.00');

            // Borders for group
            $sheet->getStyle($groupRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D1D5DB');
            $sheet->getStyle("A{$endRow}:{$lastColumn}{$endRow}")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB('064E3B');

            $row += $numRows;
        }

        // Auto-fit column widths
        foreach (range('A', 'S') as $columnID) {
            $sheet->getColumnDimension($columnID)->setAutoSize(true);
        }

        if ($visibleColumns !== null) {
            foreach (array_reverse($headers, preserve_keys: true) as $column => [$key]) {
                if ($key !== null && ! in_array($key, $visibleColumns, true)) {
                    $sheet->removeColumn($column);
                }
            }
        }

        if ($visibleColumns === [] && ! $showRemarks) {
            $sheet->setCellValue('A5', 'No exportable columns selected.');
        }

        $lastColumn = $sheet->getHighestDataColumn(5);

        // Document header
        $sheet->setCellValue('A1', 'NATIONAL FOOD AUTHORITY');
        $sheet->setCellValue('A2', 'ACTUAL MILLING RECOVERY (AMR) REPORT');

        $filterText = 'Branch: '.($filters['branch'] ?? 'All Branches').' | Warehouse: '.($filters['warehouse'] ?? 'All Warehouses').' | GMR Status: '.($filters['gmr_status'] ?? 'Ongoing').' | Generated on: '.now()->format('Y-m-d H:i:s');
        $sheet->setCellValue('A3', $filterText);

        if ($lastColumn !== 'A') {
            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->mergeCells("A2:{$lastColumn}2");
            $sheet->mergeCells("A3:{$lastColumn}3");
        }

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->setColor(new Color('064E3B'));
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11);
        $sheet->getStyle('A3')->getFont()->setSize(9)->setItalic(true)->setColor(new Color('4B5563'));

        $sheet->getStyle('A1:A3')->getAlignment()->setHorizontal(
            $lastColumn === 'A' ? Alignment::HORIZONTAL_LEFT : Alignment::HORIZONTAL_CENTER,
        );

        $sheet->freezePane('A6');

        $writer = new Xlsx($spreadsheet);
        $filename = 'AMR_Report_'.now()->format('Y-m-d_His').'.xlsx';

        return response()->streamDownload(
            function () use ($writer): void {
                $writer->save('php://output');
            },
            $filename,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
        );
    }

    /**
     * Generate and download a PDF file for the AMR report.
     *
     * @param  Collection<int, mixed>  $recordGroups
     * @param  array{branch?: ?string, warehouse?: ?string, gmr_status?: ?string}  $filters
     * @param  list<string>|null  $visibleColumns
     */
    public function exportPdf(Collection $recordGroups, array $filters = [], ?array $visibleColumns = null): Response
    {
        $pdf = Pdf::loadView('reports.pdf.amr', [
            'recordGroups' => $recordGroups,
            'filterBranch' => $filters['branch'] ?? null,
            'filterWarehouse' => $filters['warehouse'] ?? null,
            'visibleColumns' => $visibleColumns,
            'filterGmrStatus' => $filters['gmr_status'] ?? 'Ongoing',
            'generatedAt' => now()->format('F d, Y h:i A'),
        ]);

        $pdf->setPaper('a4', 'landscape');
        $pdf->setOption('isPhpEnabled', true);

        $filename = 'AMR_Report_'.now()->format('Y-m-d_His').'.pdf';

        return $pdf->download($filename);
    }
}
