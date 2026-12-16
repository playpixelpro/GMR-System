<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: A4 landscape; margin: 1in .5in .5in; }
        body { font-family: DejaVu Sans, sans-serif; color: #222; font-size: 11pt; }
        .top { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .top td { vertical-align: top; }
        .center { text-align: center; }
        .right { text-align: right; }
        .right.meta { text-align: left; }
        .annex-label { text-align: right; font-weight: bold; margin-bottom: 5pt; }
        .agency { font-size: 14pt; font-weight: bold; }
        .title { font-size: 14pt; font-weight: bold; margin-top: 8px; letter-spacing: .4px; }
        .meta { line-height: 1.3; }
        .line { display: inline-block; min-width: 95px; border-bottom: 1px solid #555; }
        .grid { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9.5pt; }
        .grid th, .grid td { border: 1px solid #333; padding: 1.5pt 1pt; text-align: center; height: 20pt; }
        .grid th { font-weight: bold; background: #f0f1f2; }
        .grid .net-kg { font-size: 7.5pt; text-align: right; white-space: nowrap; padding-right: 3pt; }
        .grid td { font-size: 8.5pt; }
        .left { text-align: left !important; }
        .strong { font-weight: bold; }
        .footer { width: 100%; border-collapse: collapse; margin-top: 20pt; }
        .footer td { vertical-align: top; padding: 0 6px; }
        .footer td:first-child { width: 20%; }
        .footer td:nth-child(2), .footer td:nth-child(3) { width: 40%; }
        .signature { border-top: 1px solid #555; text-align: center; margin-top: 26pt; padding-top: 2px; }
        .remarks-lines { margin-top: 10px; line-height: 1.6; }
    </style>
</head>
<body>
<table class="top">
    <tr>
        <td class="meta" style="width:30%">Rice Mill: <span class="line">{{ $report->rice_mill }}</span><br>Location: <span class="line">{{ $report->location }}</span></td>
        <td class="center" style="width:40%"><div class="agency">NATIONAL FOOD AUTHORITY</div>Region: <span class="line">{{ $report->region }}</span><br>Branch: <span class="line">{{ $pile->warehouse?->branch?->name }}</span><div class="title">TEST MILLING REPORT</div></td>
        <td class="right meta" style="width:30%"><div class="annex-label">Annex 7</div><div>Date: <span class="line">{{ $report->report_date?->format('F d, Y') }}</span></div><div>Type of Mill: <span class="line">{{ $report->mill_type }}</span></div><div>Input Capacity (12-hr): <span class="line">{{ number_format((float) $report->input_capacity_tons, 3) }}</span> tons</div><div>Milling Degree: <span class="line">{{ $report->milling_degree }}</span></div></td>
    </tr>
</table>

<table class="grid">
    <colgroup>
        <col style="width:3.2%"><col style="width:5.3%"><col style="width:5.3%"><col style="width:5%"><col style="width:9.4%">
        <col style="width:9.4%"><col style="width:5%"><col style="width:9.4%"><col style="width:5%"><col style="width:9.4%">
        <col style="width:5%"><col style="width:9.4%"><col style="width:5%"><col style="width:9.4%"><col style="width:4.8%">
    </colgroup>
    <thead>
        <tr><th rowspan="3">Trial<br>No.</th><th rowspan="3">Time<br>Started</th><th rowspan="3">Time<br>Finished</th><th colspan="2">PALAY INPUT</th><th colspan="8">RICE AND BY-PRODUCTS OUTPUT</th><th colspan="2" rowspan="2">LOSSES</th></tr>
        <tr><th rowspan="2">Variety</th><th rowspan="2">Net kg</th><th colspan="2">RICE</th><th colspan="2">BY-PRODUCTS</th><th colspan="2">HULL</th><th colspan="2">TOTAL</th></tr>
        <tr><th>Net kg</th><th>%</th><th>Net kg</th><th>%</th><th>Net kg</th><th>%</th><th>Net kg</th><th>%</th><th>Net kg</th><th>%</th></tr>
    </thead>
    <tbody>
        @php($percentage = fn ($value, $input) => $input > 0 ? number_format(($value / $input) * 100, 2) : '0.00')
        @foreach($rows as $row)
            <tr>
                <td>{{ $row['trial'] }}</td><td>{{ $row['time_started'] ? substr($row['time_started'], 0, 5) : '' }}</td><td>{{ $row['time_finished'] ? substr($row['time_finished'], 0, 5) : '' }}</td>
                <td>{{ $row['variety'] }}</td><td class="net-kg">{{ number_format($row['input'], 3) }}</td>
                <td class="net-kg">{{ number_format($row['rice'], 3) }}</td><td>{{ $percentage($row['rice'], $row['input']) }}</td>
                <td class="net-kg">{{ number_format($row['by_products'], 3) }}</td><td>{{ $percentage($row['by_products'], $row['input']) }}</td>
                <td class="net-kg">{{ number_format($row['hull'], 3) }}</td><td>{{ $percentage($row['hull'], $row['input']) }}</td>
                <td class="net-kg">{{ number_format($row['total'], 3) }}</td><td>{{ $percentage($row['total'], $row['input']) }}</td>
                <td class="net-kg">{{ number_format($row['losses'], 3) }}</td><td>{{ $percentage($row['losses'], $row['input']) }}</td>
            </tr>
        @endforeach
        <tr class="strong"><td colspan="5">TOTAL</td>
            @foreach(['rice', 'by_products', 'hull', 'total', 'losses'] as $key)<td class="net-kg">{{ number_format($totals[$key], 3) }}</td><td>{{ $percentage($totals[$key], $totals['input']) }}</td>@endforeach
        </tr>
        <tr class="strong"><td colspan="5">AVERAGE</td>
            @foreach(['rice', 'by_products', 'hull', 'total', 'losses'] as $key)<td class="net-kg">{{ number_format($averages[$key], 3) }}</td><td>{{ $percentage($averages[$key], $averages['input']) }}</td>@endforeach
        </tr>
    </tbody>
</table>

<table class="footer">
    <tr>
        <td>Remarks:<div class="remarks-lines">{{ $report->remarks }}</div></td>
        <td><div class="center"><em>Prepared and Certified Correct by:</em></div><div class="signature">{{ $report->prepared_by }}<br>Milling Supervisor</div><div class="signature">Ricemill Owner / Representative</div></td>
        <td><div class="center"><em>Noted By:</em></div><div class="signature">{{ $report->noted_by }}<br>Branch Manager</div></td>
    </tr>
</table>
</body>
</html>
