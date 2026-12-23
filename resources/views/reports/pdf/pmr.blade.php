<!DOCTYPE html>
<html lang="en" data-theme="light" class="light" style="color-scheme: light;">
<head>
    <meta charset="UTF-8">
    <title>PMR Report</title>
    <style>
        @page {
            margin: 12mm 8mm 15mm 8mm;
            size: a4 landscape;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 8px;
            color: #1a202c;
            line-height: 1.2;
            margin: 0;
            padding: 0;
        }
        .header {
            text-align: center;
            margin-bottom: 12px;
            border-bottom: 1.5px solid #047857;
            padding-bottom: 8px;
        }
        .header h1 {
            font-size: 13px;
            font-weight: bold;
            margin: 0 0 2px 0;
            color: #064e3b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .header h2 {
            font-size: 11px;
            font-weight: bold;
            margin: 0 0 4px 0;
            color: #111827;
        }
        .header .meta {
            font-size: 8px;
            color: #4b5563;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        th, td {
            border: 0.5px solid #9ca3af;
            padding: 3.5px 3px;
            word-wrap: break-word;
        }
        th {
            background-color: #064e3b;
            color: #ffffff;
            font-weight: bold;
            font-size: 7.5px;
            text-align: center;
            text-transform: uppercase;
        }
        tr:nth-child(even) {
            background-color: #f9fafb;
        }
        .group-separator {
            border-bottom: 1.5px solid #064e3b !important;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .font-bold { font-weight: bold; }
        .text-primary { color: #047857; }
        .text-error { color: #dc2626; }
        .badge {
            display: inline-block;
            padding: 1px 4px;
            font-size: 7px;
            font-weight: bold;
            border-radius: 3px;
        }
        .badge-success { background-color: #d1fae5; color: #065f46; }
        .badge-warning { background-color: #fef3c7; color: #92400e; }
        .badge-danger { background-color: #fee2e2; color: #991b1b; }
        .badge-neutral { background-color: #e5e7eb; color: #374151; }
        .footer {
            position: fixed;
            bottom: -10mm;
            left: 0;
            right: 0;
            height: 8mm;
            border-top: 0.5px solid #d1d5db;
            padding-top: 3px;
            font-size: 7.5px;
            color: #6b7280;
            display: table;
            width: 100%;
        }
        .footer-left { display: table-cell; text-align: left; width: 33%; }
        .footer-center { display: table-cell; text-align: center; width: 34%; }
        .footer-right { display: table-cell; text-align: right; width: 33%; }
    </style>
</head>
<body>
    <div class="header">
        <h1>National Food Authority</h1>
        <h2>Potential Milling Recovery (PMR) Report</h2>
        <p style="font-size: 7px; margin: 0 0 3px;">Note: Volume values shown are before test milling.</p>
        <div class="meta">
            Branch: <strong>{{ $filterBranch ?? 'All Branches' }}</strong> &nbsp;|&nbsp;
            Warehouse: <strong>{{ $filterWarehouse ?? 'All Warehouses' }}</strong> &nbsp;|&nbsp;
            GMR Status: <strong>{{ $filterGmrStatus ?? 'Ongoing' }}</strong> &nbsp;|&nbsp;
            Generated on: <strong>{{ $generatedAt }}</strong>
        </div>
    </div>

    @php
        $showRemarks = ($filterGmrStatus ?? null) === 'Pending';
        $columns = array_fill_keys($visibleColumns ?? array_diff(\App\Models\ReportColumnSetting::defaultColumns('pmr'), ['actions']), true);
        $columnCount = count($columns) + (int) $showRemarks;
        $showTrials = isset($columns['trial']) || isset($columns['recovery_rate']);
    @endphp
    <table>
        <thead>
            <tr>
                @if (isset($columns['no']))
                    <th style="width: 25px;">No.</th>
                @endif
                @if (isset($columns['branch']))
                    <th style="width: {{ $showRemarks ? 70 : 80 }}px;">Branch</th>
                @endif
                @if (isset($columns['warehouse']))
                    <th style="width: {{ $showRemarks ? 75 : 90 }}px;">Warehouse</th>
                @endif
                @if (isset($columns['pile_number']))
                    <th style="width: 50px;">Pile No.</th>
                @endif
                @if (isset($columns['variety']))
                    <th style="width: {{ $showRemarks ? 65 : 80 }}px;">Variety</th>
                @endif
                @if (isset($columns['purity']))
                    <th style="width: 45px;">Purity (%)</th>
                @endif
                @if (isset($columns['mc']))
                    <th style="width: 40px;">MC (%)</th>
                @endif
                @if (isset($columns['quality']))
                    <th style="width: 60px;">Quality</th>
                @endif
                @if (isset($columns['aged_months']))
                    <th style="width: 40px;">Aged (mos)</th>
                @endif
                @if (isset($columns['volume_bags']))
                    <th style="width: 65px;">Volume (bags)</th>
                @endif
                @if (isset($columns['trial']))
                    <th style="width: 40px;">Trial</th>
                @endif
                @if (isset($columns['recovery_rate']))
                    <th style="width: 55px;">Recovery Rate (%)</th>
                @endif
                @if (isset($columns['mean']))
                    <th style="width: 55px;">Mean (%)</th>
                @endif
                @if (isset($columns['pmr_rate']))
                    <th style="width: 55px;">PMR (%)</th>
                @endif
                @if (isset($columns['status']))
                    <th style="width: 70px;">Status</th>
                @endif
                @if ($showRemarks)
                    <th style="width: 115px;">Remarks</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($columnCount > 0 ? $recordGroups : [] as $group)
                @php
                    $groupIndex = $loop->iteration;
                    $records = is_array($group) || $group instanceof \ArrayAccess ? $group['records'] : $group;
                    $calculation = is_array($group) || $group instanceof \ArrayAccess ? ($group['calculation'] ?? null) : null;
                    if (! $calculation) {
                        $calculation = app(\App\Services\PmrCalculationService::class)->calculateForGroup($records);
                    }
                    $trialRecords = $records->keyBy('trial_number');
                    $firstRecord = $records->first();
                    $pile = is_array($group) || $group instanceof \ArrayAccess ? ($group['pile'] ?? $firstRecord?->pile) : $firstRecord?->pile;
                    $warehouseName = is_array($group) || $group instanceof \ArrayAccess ? ($group['warehouse_name'] ?? $pile?->warehouse?->name ?? $firstRecord?->warehouse_name ?? '—') : ($firstRecord?->warehouse_name ?? $pile?->warehouse?->name ?? '—');
                    $branchName = is_array($group) || $group instanceof \ArrayAccess ? ($group['branch_name'] ?? $pile?->warehouse?->branch?->name ?? $firstRecord?->pile?->warehouse?->branch?->name ?? '—') : ($pile?->warehouse?->branch?->name ?? $firstRecord?->pile?->warehouse?->branch?->name ?? '—');
                    $pileNumber = is_array($group) || $group instanceof \ArrayAccess ? ($group['pile_number'] ?? $pile?->pile_number ?? $pile?->number ?? $firstRecord?->pile_number ?? '—') : ($pile?->pile_number ?? $pile?->number ?? $firstRecord?->pile_number ?? '—');
                    $variety = is_array($group) || $group instanceof \ArrayAccess ? ($group['variety'] ?? $pile?->variety ?? $firstRecord?->variety ?? '—') : ($pile?->variety ?? $firstRecord?->variety ?? '—');
                    $purity = is_array($group) || $group instanceof \ArrayAccess ? ($group['purity'] ?? $pile?->purity ?? $firstRecord?->purity ?? 0) : ($pile?->purity ?? $firstRecord?->purity ?? 0);
                    $mc = is_array($group) || $group instanceof \ArrayAccess ? ($group['mc'] ?? $pile?->mc ?? $firstRecord?->mc ?? 0) : ($pile?->mc ?? $firstRecord?->mc ?? 0);
                    $quality = is_array($group) || $group instanceof \ArrayAccess ? ($group['quality'] ?? $pile?->quality ?? $firstRecord?->quality ?? '') : ($pile?->quality ?? $firstRecord?->quality ?? '');
                    $agedMonths = is_array($group) || $group instanceof \ArrayAccess ? ($group['aged_months'] ?? $pile?->aged_months ?? $firstRecord?->aged_months ?? 0) : ($pile?->aged_months ?? $firstRecord?->aged_months ?? 0);
                    $volumeKg = is_array($group) || $group instanceof \ArrayAccess ? ($group['volume_kg'] ?? $pile?->volume_kg ?? $firstRecord?->volume_kg ?? 0) : ($pile?->volume_kg ?? $firstRecord?->volume_kg ?? 0);
                    $mean = is_array($group) || $group instanceof \ArrayAccess ? ($group['mean'] ?? $calculation->mean) : $calculation->mean;
                    $stdDev = is_array($group) || $group instanceof \ArrayAccess ? ($group['standard_deviation'] ?? $calculation->standardDeviation) : $calculation->standardDeviation;
                    $amrRateValue = is_array($group) || $group instanceof \ArrayAccess ? ($group['amr_rate'] ?? null) : null;
                    $pmrRateValue = $calculation->pmrRate ?? ($records->isNotEmpty() ? $mean : null);
                    $maxTrials = max(3, $trialRecords->keys()->max() ?? 3);

                    $reest = app(\App\Services\PmrCalculationService::class)->evaluateReestablishment($pmrRateValue, $amrRateValue);

                    if ($showRemarks) {
                        $statusBadge = 'badge-neutral';
                        $statusText = 'Pending';
                    } elseif ($records->isEmpty()) {
                        $statusBadge = 'badge-neutral';
                        $statusText = 'Pending (0/3)';
                    } elseif ($calculation->isHistoricalLegacy()) {
                        $statusBadge = 'badge-neutral';
                        $statusText = 'Historical Legacy';
                    } elseif ($reest['is_pmr_below_60']) {
                        $statusBadge = 'badge-danger';
                        $statusText = 'PMR ≤ 60%';
                    } elseif ($reest['is_pmr_below_amr']) {
                        $statusBadge = 'badge-warning';
                        $statusText = 'PMR < AMR';
                    } elseif ($reest['is_amr_divergent_from_pmr']) {
                        $statusBadge = 'badge-warning';
                        $statusText = 'Divergent';
                    } elseif ($calculation->isValid) {
                        $statusBadge = 'badge-success';
                        $statusText = 'Recommended';
                    } elseif ($calculation->isInvalidOutliers()) {
                        $statusBadge = 'badge-danger';
                        $statusText = 'Invalid Outliers';
                    } elseif ($calculation->isInvalidCv()) {
                        $statusBadge = 'badge-danger';
                        $statusText = 'Invalid CV > 5%';
                    } else {
                        $statusBadge = 'badge-neutral';
                        $statusText = 'Incomplete';
                    }
                    $maxTrials = $showTrials ? $maxTrials : 1;
                @endphp

                @for ($trial = 1; $trial <= $maxTrials; $trial++)
                    @php
                        $record = $trialRecords->get($trial);
                        $isLastTrial = ($trial === $maxTrials);
                    @endphp
                    <tr class="{{ $isLastTrial ? 'group-separator' : '' }}">
                        @if ($trial === 1)
                            @if (isset($columns['no']))
                                <td rowspan="{{ $maxTrials }}" class="text-center font-bold">{{ $groupIndex }}</td>
                            @endif
                            @if (isset($columns['branch']))
                                <td rowspan="{{ $maxTrials }}" class="text-left">{{ $branchName }}</td>
                            @endif
                            @if (isset($columns['warehouse']))
                                <td rowspan="{{ $maxTrials }}" class="text-left font-bold">{{ $warehouseName }}</td>
                            @endif
                            @if (isset($columns['pile_number']))
                                <td rowspan="{{ $maxTrials }}" class="text-center font-bold">{{ $pileNumber }}</td>
                            @endif
                            @if (isset($columns['variety']))
                                <td rowspan="{{ $maxTrials }}" class="text-left">{{ $variety }}</td>
                            @endif
                            @if (isset($columns['purity']))
                                <td rowspan="{{ $maxTrials }}" class="text-right">{{ number_format((float) $purity, 2) }}</td>
                            @endif
                            @if (isset($columns['mc']))
                                <td rowspan="{{ $maxTrials }}" class="text-right">{{ number_format((float) $mc, 1) }}</td>
                            @endif
                            @if (isset($columns['quality']))
                                <td rowspan="{{ $maxTrials }}" class="text-center">{{ strtoupper(str_replace('_', ' ', $quality ?: '—')) }}</td>
                            @endif
                            @if (isset($columns['aged_months']))
                                <td rowspan="{{ $maxTrials }}" class="text-center">{{ $agedMonths }}</td>
                            @endif
                            @if (isset($columns['volume_bags']))
                                <td rowspan="{{ $maxTrials }}" class="text-right font-bold">{{ number_format((float) $volumeKg / 50, 3) }}</td>
                            @endif
                        @endif

                        @if (isset($columns['trial']))
                            <td class="text-center">{{ $trial }}</td>
                        @endif
                        @if (isset($columns['recovery_rate']))
                            <td class="text-right font-bold text-primary">{{ $record ? number_format($record->recovery_rate_percentage, 2) : '—' }}</td>
                        @endif

                        @if ($trial === 1)
                            @if (isset($columns['mean']))
                                <td rowspan="{{ $maxTrials }}" class="text-right font-bold">{{ $mean !== null ? number_format($mean, 2) : '—' }}</td>
                            @endif
                            @if (isset($columns['pmr_rate']))
                                <td rowspan="{{ $maxTrials }}" class="text-right font-bold text-primary">{{ $pmrRateValue !== null ? number_format($pmrRateValue, 2) : '—' }}</td>
                            @endif
                            @if (isset($columns['status']))
                                <td rowspan="{{ $maxTrials }}" class="text-center">
                                    <span class="badge {{ $statusBadge }}">{{ $statusText }}</span>
                                </td>
                            @endif
                            @if ($showRemarks)
                                <td rowspan="{{ $maxTrials }}" class="text-left">
                                    @foreach (\App\Services\PendingMillingRemarks::forCalculation($calculation, $reest['reasons']) as $remark)
                                        <div>{{ $remark }}</div>
                                    @endforeach
                                </td>
                            @endif
                        @endif
                    </tr>
                @endfor
            @empty
                <tr>
                    <td colspan="{{ max(1, $columnCount) }}" class="text-center" style="padding: 20px;">{{ $columnCount > 0 ? 'No PMR records found matching the criteria.' : 'No exportable columns selected.' }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        <div class="footer-left">NFA GMR System &bull; Confidential</div>
        <div class="footer-center">Potential Milling Recovery (PMR) Report</div>
        <div class="footer-right"></div>
    </div>

    <script type="text/php">
        if (isset($pdf)) {
            $pdf->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics) {
                $font = $fontMetrics->get_font('helvetica', 'normal');
                $size = 7.5;
                $text = "Page " . $pageNumber . " of " . $pageCount;
                $textWidth = $fontMetrics->get_text_width($text, $font, $size);
                $rightMargin = 8 * (72 / 25.4);
                $x = $canvas->get_width() - $rightMargin - $textWidth;
                $y = $canvas->get_height() - 38.3;
                $canvas->text($x, $y, $text, $font, $size, [0.42, 0.45, 0.50]);
            });
        }
    </script>
</body>
</html>
