@extends('layouts.app')

@section('title', 'Test Milling Report Unavailable')

@section('content')
<div class="mx-auto max-w-2xl space-y-4">
    <div class="card border border-warning/30 bg-base-100 p-6 shadow-sm">
        <div class="flex items-start gap-3">
            <span class="icon-[tabler--alert-triangle] mt-0.5 size-6 shrink-0 text-warning"></span>
            <div>
                <h1 class="text-lg font-semibold">Test Milling Report Unavailable</h1>
                <p class="mt-2 text-sm text-base-content/70">{{ $message }}</p>
                <p class="mt-2 text-sm text-base-content/70">{{ strtoupper($formType) }} · {{ $pile->warehouse?->name ?? 'No warehouse' }} · Pile {{ $pile->pile_number ?? $pile->number ?? $pile->id }}</p>
            </div>
        </div>
        <div class="mt-5 flex flex-wrap justify-end gap-2">
            <a href="{{ route($formType.'.index') }}" class="btn btn-outline btn-sm">Back to {{ strtoupper($formType) }} Report</a>
            <a href="{{ route('test-milling-reports.index', ['form_type' => $formType]) }}" class="btn btn-primary btn-sm">Back to Test Milling List</a>
        </div>
    </div>
</div>
@endsection
