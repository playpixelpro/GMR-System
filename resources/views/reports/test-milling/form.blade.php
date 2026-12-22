@extends('layouts.app')

@section('title', 'Test Milling Report')

@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-xl font-semibold">Annex 7 — Test Milling Report</h1>
        <p class="text-sm text-base-content/60">{{ strtoupper($formType) }} · {{ $pile->warehouse?->name }} · Pile {{ $pile->pile_number ?? $pile->number }} · Cycle {{ $pile->cycle_number ?? 1 }}</p>
    </div>
    <a href="{{ route('test-milling-reports.index', request()->query()) }}" class="btn btn-outline btn-sm">Back to list</a>
</div>

@if ($isReadOnly)
    <div class="alert alert-warning mb-4">
        <span>This pile cycle is {{ $pile->isGmrVoided() ? 'marked invalid' : 'archived after milling' }}. Its report details are read-only; historical reports remain available.</span>
    </div>
@endif

@can('manage-test-milling-reports')
<div class="alert alert-info mb-4 text-sm">Fill in the missing mill, timing, by-product, hull, and signatory information. Palay input, variety, rice output, and trial numbers come from the selected {{ strtoupper($formType) }} trials.</div>

@endcan

@if($conductNumbers->count() > 1)
    <form method="GET" action="{{ route('test-milling-reports.show', [$formType, $pile]) }}" class="card mb-4 border border-base-content/10 bg-base-100 p-4 shadow-sm">
        <label class="form-control max-w-lg">
            <span class="label-text mb-2 font-semibold">Test Milling Conduct</span>
            <select name="conduct_number" class="select select-bordered" onchange="this.form.submit()">
                @foreach($conductNumbers as $number)
                    <option value="{{ $number }}" @selected($conductNumber === (int) $number)>{{ $conductOptions[$number] }}{{ (int) $number === (int) $conductNumbers->max() ? ' (Latest)' : '' }}</option>
                @endforeach
            </select>
        </label>
    </form>
@endif

@if($errors->any())
    <div class="alert alert-error mb-4"><ul class="list-disc ps-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ route('test-milling-reports.save', [$formType, $pile]) }}" class="space-y-4">
    @csrf
    <input type="hidden" name="conduct_number" value="{{ $conductNumber }}">
    <fieldset @if ($isReadOnly || ! auth()->user()?->can('manage-test-milling-reports')) disabled @endif class="space-y-4">
    <section class="card border border-base-content/10 bg-base-100 p-4 shadow-sm">
        <h2 class="mb-4 font-semibold">Report Details</h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <label class="form-control"><span class="label-text mb-1">Date</span><input type="date" name="report_date" value="{{ old('report_date', $report->report_date?->format('Y-m-d')) }}" class="input input-bordered" required></label>
            <label class="form-control"><span class="label-text mb-1">Region</span><input name="region" value="{{ old('region', $report->region) }}" class="input input-bordered" required></label>
            <label class="form-control"><span class="label-text mb-1">Rice Mill</span><input name="rice_mill" value="{{ old('rice_mill', $report->rice_mill) }}" class="input input-bordered" required></label>
            <label class="form-control"><span class="label-text mb-1">Address of Rice Mill</span><input name="location" value="{{ old('location', $report->location) }}" class="input input-bordered" required></label>
            <label class="form-control"><span class="label-text mb-1">Type of Mill</span><input name="mill_type" value="{{ old('mill_type', $report->mill_type) }}" class="input input-bordered" required></label>
            <label class="form-control"><span class="label-text mb-1">Input Capacity (12-hour, tons)</span><input type="number" name="input_capacity_tons" value="{{ old('input_capacity_tons', $report->input_capacity_tons) }}" min="0.001" step="0.001" class="input input-bordered" required></label>
            <label class="form-control"><span class="label-text mb-1">Milling Degree</span><input name="milling_degree" value="{{ old('milling_degree', $report->milling_degree) }}" class="input input-bordered" required></label>
            <label class="form-control sm:col-span-2 lg:col-span-3"><span class="label-text mb-1">Remarks</span><textarea name="remarks" rows="2" class="textarea textarea-bordered">{{ old('remarks', $report->remarks) }}</textarea></label>
        </div>
    </section>

    <section class="card border border-base-content/10 bg-base-100 p-4 shadow-sm">
        <h2 class="mb-1 font-semibold">Trial Details · Three trials</h2>
        <p class="mb-4 text-xs text-base-content/60">Total output and losses will be calculated in the report. Percentages are based on palay input.</p>
        <div class="space-y-4">
            @foreach($records as $record)
                @php($details = $report->trials->firstWhere('record_id', $record->id))
                <fieldset class="rounded-box border border-base-content/15 p-4">
                    <legend class="px-2 text-sm font-semibold">Trial {{ $record->conduct_number ? $record->conduct_number.'.'.$record->trial_number : $record->trial_number }}</legend>
                    <div class="grid grid-cols-2 gap-3 md:grid-cols-6">
                        <label class="form-control"><span class="label-text mb-1">Variety (AMR/PMR)</span><input value="{{ $record->variety ?? $pile->variety ?? 'Missing in source report' }}" class="input input-bordered input-sm" readonly></label>
                        <label class="form-control"><span class="label-text mb-1">Palay Input (kg, AMR/PMR)</span><input value="{{ $record->palay_input_kg ?? 'Missing in source report' }}" class="input input-bordered input-sm" readonly></label>
                        <label class="form-control"><span class="label-text mb-1">Rice (kg, AMR/PMR)</span><input value="{{ $record->rice_recovery_kg ?? 'Missing in source report' }}" class="input input-bordered input-sm" readonly></label>
                        <label class="form-control"><span class="label-text mb-1">Time Started</span><input type="time" name="trials[{{ $record->id }}][time_started]" value="{{ old("trials.{$record->id}.time_started", $details?->time_started ? substr($details->time_started, 0, 5) : '') }}" class="input input-bordered input-sm" required></label>
                        <label class="form-control"><span class="label-text mb-1">Time Finished</span><input type="time" name="trials[{{ $record->id }}][time_finished]" value="{{ old("trials.{$record->id}.time_finished", $details?->time_finished ? substr($details->time_finished, 0, 5) : '') }}" class="input input-bordered input-sm" required></label>
                        <label class="form-control"><span class="label-text mb-1">By-products (kg)</span><input type="number" min="0" step="0.001" name="trials[{{ $record->id }}][by_products_kg]" value="{{ old("trials.{$record->id}.by_products_kg", $details?->by_products_kg) }}" class="input input-bordered input-sm" required></label>
                        <label class="form-control"><span class="label-text mb-1">Hull (kg)</span><input type="number" min="0" step="0.001" name="trials[{{ $record->id }}][hull_kg]" value="{{ old("trials.{$record->id}.hull_kg", $details?->hull_kg) }}" class="input input-bordered input-sm" required></label>
                        <div class="col-span-2 flex items-end text-xs text-base-content/60 md:col-span-4">Source values are read-only here. Update missing variety, palay, or rice values in the {{ strtoupper($formType) }} report: <a class="link link-primary ms-1" href="{{ route('records.create', ['type' => $formType, 'pile_id' => $pile->id]) }}">Edit source trials</a>.</div>
                    </div>
                </fieldset>
            @endforeach
        </div>
    </section>

    <section class="card border border-base-content/10 bg-base-100 p-4 shadow-sm">
        <h2 class="mb-4 font-semibold">Certification</h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <label class="form-control"><span class="label-text mb-1">Prepared and Certified Correct by — Milling Supervisor</span><input name="prepared_by" value="{{ old('prepared_by', $report->prepared_by) }}" class="input input-bordered" required></label>
            <label class="form-control"><span class="label-text mb-1">Noted by — Branch Manager</span><input name="noted_by" value="{{ old('noted_by', $report->noted_by) }}" class="input input-bordered" required></label>
        </div>
    </section>

    </fieldset>
    @can('manage-test-milling-reports')
    <div class="flex justify-end"><button type="submit" class="btn btn-primary"><span class="icon-[tabler--file-type-pdf] size-4"></span>Save and Generate PDF</button></div>
    @endcan
</form>
@endsection
