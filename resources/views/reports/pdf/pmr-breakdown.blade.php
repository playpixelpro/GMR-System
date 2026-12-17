@php
    $records = $group['records'];
    $calculation = $group['calculation'];
    $pile = $group['pile'] ?? null;
    $warehouseName = $group['warehouse_name'] ?? $pile?->warehouse?->name ?? '—';
    $pileNumber = $group['pile_number'] ?? $pile?->pile_number ?? $pile?->number ?? '—';
    $variety = $group['variety'] ?? $pile?->variety ?? '—';
    $pmrRateValue = $calculation->pmrRate ?? $group['mean'] ?? null;
    $amrRateValue = $group['amr_rate'] ?? null;
    $hasPmrTrials = $records->isNotEmpty();
    $reestablishment = app(\App\Services\PmrCalculationService::class)->evaluateReestablishment($pmrRateValue, $amrRateValue);
    $difference = $pmrRateValue !== null && $amrRateValue !== null ? round($pmrRateValue - $amrRateValue, 2) : null;
    $reestablishmentStatus = ! $hasPmrTrials
        ? 'Pending PMR trials'
        : ($reestablishment['requires_reestablishment']
            ? 'Re-establishment required'
            : ($calculation->isValid ? 'Established / Passed' : 'Pending'));
    $statusLabel = $calculation->isHistoricalLegacy()
        ? 'Historical legacy record'
        : ($calculation->isValid ? 'Calculation valid' : ($calculation->isInvalid() ? 'Retest required' : ($hasPmrTrials ? 'Calculation incomplete' : 'Pending PMR trials')));
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>PMR Computation Breakdown</title>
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
                <p class="report-title">PMR Statistical Evaluation — Computation Breakdown</p>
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

    <div class="notice"><strong>{{ $statusLabel }}:</strong> {{ \Illuminate\Support\Str::limit($calculation->statusMessage, 260) }}</div>

    <div class="section-title">Outlier boundary parameters (±2% of median)</div>
    <table class="stats">
        <tr>
            <td><span class="label">Median recovery</span><span class="stat-value">{{ $calculation->getFormattedMedian() }}</span></td>
            <td><span class="label">Lower limit (−2%)</span><span class="stat-value">{{ $calculation->getFormattedLowerLimit() }}</span></td>
            <td><span class="label">Upper limit (+2%)</span><span class="stat-value">{{ $calculation->getFormattedUpperLimit() }}</span></td>
        </tr>
    </table>
    <p class="formula">Recovery values outside the limits are excluded; the median is the middle sorted trial rate.</p>

    <div class="section-title">Laboratory trial evaluation and outlier status</div>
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
                <tr><td colspan="5" class="center">No laboratory milling trials entered for this pile.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">Statistical quality check (CV ≤ {{ number_format($calculation->maxCvThreshold, 2) }}%)</div>
    <table class="stats">
        <tr>
            <td><span class="label">Valid mean</span><span class="stat-value">{{ $calculation->getFormattedMean() }}</span></td>
            <td><span class="label">Sample standard deviation</span><span class="stat-value">{{ $calculation->getFormattedStandardDeviation() }}</span></td>
            <td><span class="label">Coefficient of variation</span><span class="stat-value">{{ $calculation->getFormattedCv() }}</span></td>
        </tr>
    </table>
    <p class="formula">PMR = arithmetic mean of valid trials; CV = sample standard deviation ÷ valid mean × 100.</p>

    <div class="section-title">Final PMR establishment and re-establishment criteria</div>
    <table class="summary">
        <tr><td>Valid trials</td><td>{{ $calculation->validTrialCount }} of {{ $calculation->requiredTrials }}</td></tr>
        <tr><td>Computed PMR</td><td>{{ $calculation->getFormattedPmrRate() }}</td></tr>
        <tr><td>PMR and AMR benchmark (&gt; 60.0%)</td><td>{{ $pmrRateValue === null ? 'Pending' : ($reestablishment['is_pmr_below_60'] ? 'Failed' : 'OK') }}</td></tr>
        @if ($amrRateValue !== null)
            <tr><td>Recovery relationship (PMR ≥ AMR)</td><td>{{ $reestablishment['is_pmr_below_amr'] ? 'Failed' : 'OK' }} — AMR {{ number_format($amrRateValue, 2) }}%</td></tr>
            <tr><td>Spread (PMR − AMR; maximum 3.0 pts)</td><td>{{ $difference !== null ? number_format($difference, 2).' pts' : 'Pending' }}</td></tr>
        @endif
    </table>
    <div class="final"><strong>Re-establishment status:</strong> {{ $reestablishmentStatus }}</div>

    <div class="footer"><span>NFA GMR System • Confidential</span><span>PMR Computation Breakdown</span></div>
</body>
</html>
