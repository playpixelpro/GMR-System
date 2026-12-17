@extends('layouts.app')

@section('title', 'Test Milling Report')

@section('content')
<div class="mb-4">
    <h1 class="text-xl font-semibold text-base-content">Test Milling Report</h1>
    <p class="text-sm text-base-content/60">Select an AMR or PMR pile to complete and generate its Annex 7 report.</p>
</div>

@if (session('status'))
    <div class="alert alert-info mb-4 text-sm" role="status">{{ session('status') }}</div>
@endif

<div class="alert alert-info mb-4 text-sm">Piles with less than 1,000 bags (50,000 kg) are exempt from commercial test milling and do not have a Test Milling Report.</div>

<form method="GET" action="{{ route('test-milling-reports.index') }}" class="card mb-4 border border-base-content/10 bg-base-100 p-4 shadow-sm">
    <div class="grid grid-cols-1 items-end gap-4 md:grid-cols-4">
        <label class="form-control">
            <span class="label-text mb-2 text-sm font-semibold">Report Type</span>
            <select name="form_type" class="select select-bordered min-h-11 w-full" onchange="this.form.submit()">
                <option value="amr" @selected($filters['form_type'] === 'amr')>AMR</option>
                <option value="pmr" @selected($filters['form_type'] === 'pmr')>PMR / Laboratory</option>
            </select>
        </label>
        <label class="form-control">
            <span class="label-text mb-2 text-sm font-semibold">Branch</span>
            <select name="branch_id" class="select select-bordered min-h-11 w-full" onchange="this.form.submit()" @disabled(auth()->user()?->isBranchRestricted())>
                @unless(auth()->user()?->isBranchRestricted())<option value="">All Branches</option>@endunless
                @foreach($branches as $branch)<option value="{{ $branch->id }}" @selected($filters['branch_id'] === $branch->id)>{{ $branch->name }}</option>@endforeach
            </select>
            @if(auth()->user()?->isBranchRestricted())<input type="hidden" name="branch_id" value="{{ auth()->user()->branch_id }}">@endif
        </label>
        <label class="form-control">
            <span class="label-text mb-2 text-sm font-semibold">Warehouse</span>
            <select name="warehouse_id" class="select select-bordered min-h-11 w-full" onchange="this.form.submit()">
                <option value="">All Warehouses</option>
                @foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected($filters['warehouse_id'] === $warehouse->id)>{{ $warehouse->name }}</option>@endforeach
            </select>
        </label>
        <label class="form-control">
            <span class="label-text mb-2 text-sm font-semibold">GMR Status</span>
            <select name="gmr_filter" class="select select-bordered min-h-11 w-full" onchange="this.form.submit()">
                <option value="ongoing" @selected($filters['gmr_filter'] === 'ongoing')>Ongoing</option>
                <option value="submitted" @selected($filters['gmr_filter'] === 'submitted')>Submitted to CO</option>
                <option value="approved" @selected($filters['gmr_filter'] === 'approved')>Approved by CO</option>
                <option value="all" @selected($filters['gmr_filter'] === 'all')>All</option>
            </select>
        </label>
    </div>
</form>

<div class="card overflow-hidden border border-base-content/10 bg-base-100 shadow-sm">
    <div class="overflow-x-auto">
        <table class="table table-sm w-full">
            <thead><tr class="bg-base-200/60 text-xs uppercase"><th>No.</th><th>Branch</th><th>Warehouse</th><th>Pile</th><th>Variety</th><th>Trials</th><th>Test Milling Date</th><th>Status</th><th class="text-end">Report</th></tr></thead>
            <tbody>
                @forelse($piles as $pile)
                    @php
                        $records = $filters['form_type'] === 'amr' ? $pile->amrRecords : $pile->pmrRecords;
                        $report = $pile->testMillingReports->first();
                    @endphp
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ $pile->warehouse?->branch?->name ?? '—' }}</td>
                        <td>{{ $pile->warehouse?->name ?? '—' }}</td>
                        <td>{{ $pile->pile_number ?? $pile->number ?? '—' }}</td>
                        <td>{{ $pile->variety ?? $records->first()?->variety ?? '—' }}</td>
                        <td>{{ $records->count() }}</td>
                        <td>{{ $records->pluck('test_milling_date')->filter()->map(fn ($date) => $date->format('M d, Y'))->unique()->join(', ') ?: '—' }}</td>
                        <td>{{ ucfirst($pile->gmr_status ?? 'ongoing') }}</td>
                        <td class="text-end">
                            <a href="{{ route('test-milling-reports.show', [$filters['form_type'], $pile]) }}" class="btn btn-primary btn-sm">
                                <span class="icon-[tabler--file-pencil] size-4"></span>
                                @can('manage-test-milling-reports')
                                    {{ $report ? 'Open Report' : 'Complete Report' }}
                                @else
                                    View Report
                                @endcan
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="py-10 text-center text-base-content/60">No eligible {{ strtoupper($filters['form_type']) }} test milling records match these filters. Piles below 1,000 bags are exempt.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
