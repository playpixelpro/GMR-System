@php
    $records = $group['records'];
    $calculation = $group['calculation'];
    $pile = $group['pile'] ?? null;
    $warehouseName = $group['warehouse_name'] ?? $pile?->warehouse?->name ?? '—';
    $pileNumber = $group['pile_number'] ?? $pile?->pile_number ?? $pile?->number ?? '—';
    $variety = $group['variety'] ?? $pile?->variety ?? '—';
    $pmrRateValue = $group['pmr_rate'] ?? null;
    $amrRateValue = $calculation->amrRate ?? $group['mean'] ?? null;
    $hasAmrTrials = $records->isNotEmpty();
    $reestablishment = app(\App\Services\PmrCalculationService::class)->evaluateReestablishment($pmrRateValue, $amrRateValue);
    $spread = $pmrRateValue !== null && $amrRateValue !== null ? round($pmrRateValue - $amrRateValue, 2) : null;
    $reestablishmentStatus = ! $hasAmrTrials
        ? 'Pending AMR trials'
        : (($reestablishment['requires_reestablishment'] || ($amrRateValue !== null && $amrRateValue <= 60.0))
            ? 'Re-establishment required'
            : ($calculation->isValid ? 'Established / Passed' : 'Pending'));
    $mriExplanation = $calculation->getMriRemarks() ?: ($records->first()?->mri_remarks ?? null);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>AMR Computation Breakdown</title>
    <style>
        @page { size: a4 portrait; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #1f2937; font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; line-height: 1.28; }
        .header { width: 100%; border-bottom: 2px solid #166534; padding-bottom: 8px; margin-bottom: 9px; }
        .header td { vertical-align: middle; }
        .logo { width: 54px; height: 54px; object-fit: contain; }
        .agency { color: #166534; font-size: 13pt; font-weight: bold; margin: 0 0 2px; }
        .report-title { color: #111827; font-size: 10pt; font-weight: bold; margin: 0 0 3px; }
        .generated { color: #6b7280; font-size: 7.5pt; }
        .identity { width: 100%; margin: 0 0 8px; border-collapse: collapse; }
        .identity td { padding: 5px 7px; border: 1px solid #d1d5db; }
        .label { color: #6b7280; font-size: 7pt; text-transform: uppercase; }
        .value { font-weight: bold; }
        .section-title { margin: 9px 0 4px; color: #374151; font-size: 8pt; font-weight: bold; text-transform: uppercase; letter-spacing: .35px; }
        .notice { padding: 7px 9px; margin-bottom: 7px; border: 1px solid #a5b4fc; border-radius: 4px; background: #eef2ff; color: #3730a3; }
        .stats { width: 100%; border-collapse: separate; border-spacing: 5px 0; margin: 0 -5px 3px; }
        .stats td { width: 33.33%; padding: 7px; text-align: center; vertical-align: middle; border: 1px solid #d1d5db; border-radius: 4px; }
        .stat-value { display: block; margin-top: 2px; font-size: 12pt; font-weight: bold; }
        .primary { color: #3730a3; }
        .formula { margin: 3px 0 0; color: #6b7280; text-align: center; font-size: 7pt; font-style: italic; }
        .trials { width: 100%; border-collapse: collapse; }
        .trials th, .trials td { padding: 5px 6px; border: 1px solid #d1d5db; }
        .trials th { background: #f3f4f6; color: #374151; font-size: 7pt; text-align: left; text-transform: uppercase; }
        .outlier { color: #b91c1c; font-weight: bold; }
        .right { text-align: right; }
        .center { text-align: center; }
        .summary { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .summary td { padding: 5px 7px; border-bottom: 1px solid #e5e7eb; }
        .summary td:last-child { text-align: right; font-weight: bold; }
        .final { margin-top: 7px; padding: 7px 9px; border: 1px solid #d1d5db; border-radius: 4px; background: #f9fafb; }
        .small { color: #6b7280; font-size: 7pt; }
        .footer { position: fixed; bottom: -4mm; left: 0; right: 0; padding-top: 4px; border-top: 1px solid #d1d5db; color: #6b7280; font-size: 7pt; }
        .footer span:last-child { float: right; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td style="width: 64px;"><img class="logo" src="{{ $logoDataUri }}" alt="National Food Authority logo"></td>
            <td>
                <p class="agency">National Food Authority</p>
                <p class="report-title">AMR Statistical Evaluation — Computation Breakdown</p>
                <div class="generated">Generated {{ $generatedAt }}</div>
            </td>
        </tr>
    </table>

    <table class="identity">
        <tr>
            <td><div class="label">Warehouse</div><div class="value">{{ $warehouseName }}</div></td>
            <td><div class="label">Pile</div><div class="value">{{ $pileNumber }}</div></td>
            <td><div class="label">Variety</div><div class="value">{{ $variety }}</div></td>
        </tr>
    </table>

    @if ($calculation->isMriEstablished())
        <div class="notice"><strong>NFA Guideline C.3.10 — MRI establishment</strong><br>Stockpiles below 50,000 kg may establish AMR by deducting the Milling Recovery Index from PMR.</div>
        <div class="section-title">Milling Recovery Index deduction</div>
        <table class="stats">
            <tr>
                <td><span class="label">Base PMR</span><span class="stat-value">{{ number_format((float) $calculation->pmrRate, 2) }}%</span></td>
                <td><span class="label">MRI deduction</span><span class="stat-value">−{{ number_format((float) $calculation->mriRate, 2) }}%</span></td>
                <td><span class="label">Established AMR</span><span class="stat-value primary">{{ $calculation->getFormattedAmrRate() }}</span></td>
            </tr>
        </table>
        <p class="formula">AMR = PMR − MRI (standard deduction up to 3.00%)</p>
        @if ($mriExplanation)
            <p class="small"><strong>MRI explanation:</strong> {{ \Illuminate\Support\Str::limit($mriExplanation, 220) }}</p>
        @endif
    @else
        <div class="notice"><strong>{{ $calculation->isValid ? 'Calculation valid' : ($calculation->isInvalidOutliers() ? 'Invalid — outliers detected' : 'Incomplete trials') }}:</strong> {{ $calculation->statusMessage }}</div>
        <div class="section-title">Statistical distribution (±2% tolerance)</div>
        <table class="stats">
            <tr>
                <td><span class="label">Lower limit (−2%)</span><span class="stat-value">{{ $calculation->getFormattedLowerLimit() }}</span></td>
                <td><span class="label">Median recovery</span><span class="stat-value primary">{{ $calculation->getFormattedMedian() }}</span></td>
                <td><span class="label">Upper limit (+2%)</span><span class="stat-value">{{ $calculation->getFormattedUpperLimit() }}</span></td>
            </tr>
        </table>
        <p class="formula">Median = middle recovery of sorted trials; limits = median ± 2%</p>

        <div class="section-title">Trial evaluation and outlier status</div>
        <table class="trials">
            <thead><tr><th>Trial</th><th class="right">Palay input (kg)</th><th class="right">Rice recovery (kg)</th><th class="right">Recovery</th><th class="center">Status</th></tr></thead>
            <tbody>
                @forelse ($calculation->trials as $trial)
                    <tr>
                        <td>Trial {{ $trial['trial_number'] }}</td>
                        <td class="right">{{ $trial['palay_input_kg'] !== null ? number_format((float) $trial['palay_input_kg'], 2) : '—' }}</td>
                        <td class="right">{{ $trial['rice_recovery_kg'] !== null ? number_format((float) $trial['rice_recovery_kg'], 2) : '—' }}</td>
                        <td class="right">{{ number_format((float) $trial['milling_recovery'], 2) }}%</td>
                        <td @class(['center', 'outlier' => $trial['status'] === 'OUTLIER'])>{{ $trial['status'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="center">No AMR trials entered for this pile.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    <div class="section-title">Final AMR establishment and re-establishment criteria</div>
    <table class="summary">
        <tr><td>Valid trials used</td><td>{{ $calculation->validTrialCount }} of 3</td></tr>
        <tr><td>Computed AMR</td><td>{{ $calculation->getFormattedAmrRate() }}</td></tr>
        <tr><td>Benchmark rule (AMR &gt; 60.0%)</td><td>{{ $amrRateValue === null ? 'Pending' : ($amrRateValue > 60.0 ? 'OK' : 'Failed') }}</td></tr>
        @if ($pmrRateValue !== null)
            <tr><td>Recovery relationship (PMR ≥ AMR)</td><td>{{ $amrRateValue !== null && $pmrRateValue >= $amrRateValue ? 'OK' : 'Failed' }} — PMR {{ number_format($pmrRateValue, 2) }}%</td></tr>
            <tr><td>Spread (PMR − AMR; maximum 3.0 pts)</td><td>{{ $spread !== null ? number_format($spread, 2).' pts' : 'Pending' }}</td></tr>
        @endif
    </table>
    <div class="final"><strong>Re-establishment status:</strong> {{ $reestablishmentStatus }}</div>

    <div class="footer"><span>NFA GMR System • Confidential</span><span>AMR Computation Breakdown</span></div>
</body>
</html>
