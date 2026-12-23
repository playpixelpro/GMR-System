@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
@php
    $formatPercentage = static fn ($value): string => $value === null ? '—' : number_format((float) $value, 2);
    $formatTrialRate = static fn (?float $rate): string => $rate === null ? '—' : number_format($rate, 2);
@endphp

<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold text-base-content">Dashboard</h1>
    <div class="flex flex-wrap gap-2">
        @unless (auth()->user()?->hasRole('VIEWER'))
            <a href="{{ route('records.create') }}" class="btn btn-primary btn-sm">Data Entry</a>
        @endunless
        <a href="{{ route('amr.index') }}" class="btn btn-outline btn-primary btn-sm">AMR Report</a>
        <a href="{{ route('pmr.index') }}" class="btn btn-outline btn-secondary btn-sm">PMR Report</a>
        <a href="{{ route('emr.index') }}" class="btn btn-outline btn-accent btn-sm">EMR Dashboard</a>
        <a href="{{ route('gmr.summary') }}" class="btn btn-outline btn-info btn-sm">GMR Report</a>
    </div>
</div>

<form method="GET" action="{{ route('home') }}" class="mb-4 border border-base-content/30 bg-base-100 p-3 text-base-content">

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <label class="form-control">
            <span class="label-text mb-1 text-xs font-semibold uppercase">Branch</span>
            <select name="branch_id" class="select select-bordered select-sm w-full" onchange="this.form.submit()" @disabled($isBranchRestricted)>
                @unless ($isBranchRestricted)<option value="">All Branches</option>@endunless
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected($filters['branch_id'] === $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
            @if ($isBranchRestricted)<input type="hidden" name="branch_id" value="{{ auth()->user()->branch_id }}">@endif
        </label>
        <label class="form-control">
            <span class="label-text mb-1 text-xs font-semibold uppercase">Warehouse</span>
            <select name="warehouse_id" class="select select-bordered select-sm w-full" onchange="this.form.submit()">
                <option value="">All Warehouses</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}" @selected($filters['warehouse_id'] === $warehouse->id)>{{ $warehouse->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="form-control">
            <span class="label-text mb-1 text-xs font-semibold uppercase">GMR Status</span>
            <select name="gmr_filter" class="select select-bordered select-sm w-full" onchange="this.form.submit()">
                <option value="ongoing" @selected($filters['gmr_filter'] === 'ongoing')>Ongoing</option>
                <option value="pending" @selected($filters['gmr_filter'] === 'pending')>Pending</option>
                <option value="submitted" @selected($filters['gmr_filter'] === 'submitted')>Submitted to CO</option>
                <option value="approved" @selected($filters['gmr_filter'] === 'approved')>Approved by CO</option>
                <option value="all" @selected($filters['gmr_filter'] === 'all')>All</option>
            </select>
        </label>
        <div class="flex items-end">
            <a href="{{ route('home') }}" class="btn btn-ghost btn-sm">Reset Filters</a>
        </div>
    </div>
</form>

<section data-dashboard-mobile-cards class="space-y-3 2xl:hidden">
    @forelse ($rows as $row)
        <details data-dashboard-pile-card class="group overflow-hidden rounded-lg border border-base-content/30 bg-base-100 text-base-content shadow-sm">
            <summary class="flex cursor-pointer list-none items-center gap-3 p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-base-200 font-mono text-sm font-semibold">{{ $loop->iteration }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold">{{ $row['warehouse'] }}</span>
                    <span class="mt-0.5 block truncate text-xs text-base-content/70">{{ $row['branch'] }} · Pile {{ $row['pile'] }} · Cycle {{ $row['cycle_number'] ?? 1 }} @if($row['is_gmr_voided'] ?? false) · <span class="font-semibold text-error">GMR INVALID</span> @endif</span>
                </span>
                <span class="shrink-0 text-end">
                    <span class="block text-[10px] font-semibold uppercase text-base-content/60">GMR</span>
                    <span class="font-mono text-sm font-bold">{{ $formatPercentage($row['gmr']) }}</span>
                </span>
                <svg class="size-5 shrink-0 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </summary>

            <div class="space-y-3 border-t border-base-content/10 p-3">
                <dl class="grid grid-cols-2 gap-2 text-sm">
                    <div class="rounded-md bg-base-200/60 p-2">
                        <dt class="text-[10px] font-semibold uppercase text-base-content/60">Variety</dt>
                        <dd class="mt-0.5 break-words">{{ $row['variety'] ?? '—' }}</dd>
                    </div>
                    <div class="rounded-md bg-base-200/60 p-2">
                        <dt class="text-[10px] font-semibold uppercase text-base-content/60">Purity</dt>
                        <dd class="mt-0.5 font-mono">{{ $row['purity'] !== null ? number_format((float) $row['purity'], 2).'%' : '—' }}</dd>
                    </div>
                    <div class="col-span-2 rounded-md bg-base-200/60 p-2">
                        <dt class="text-[10px] font-semibold uppercase text-base-content/60">Pile Volume (bags)</dt>
                        <dd class="mt-0.5 font-mono">{{ $row['volume_bags'] !== null ? number_format((float) $row['volume_bags'], 3) : '—' }}</dd>
                    </div>
                </dl>

                <dl class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                    <div class="rounded-md border border-base-content/10 p-2">
                        <dt class="text-[10px] font-semibold uppercase text-base-content/60">AMR</dt>
                        <dd class="mt-0.5 font-mono font-semibold">
                            <button type="button" class="cursor-pointer underline underline-offset-2" data-dashboard-open="dashboard-amr-{{ $row['id'] }}">{{ $formatPercentage($row['amr']) }}</button>
                        </dd>
                    </div>
                    <div class="rounded-md border border-base-content/10 p-2">
                        <dt class="text-[10px] font-semibold uppercase text-base-content/60">PMR</dt>
                        <dd class="mt-0.5 font-mono font-semibold">
                            <button type="button" class="cursor-pointer underline underline-offset-2" data-dashboard-open="dashboard-pmr-{{ $row['id'] }}">{{ $formatPercentage($row['pmr']) }}</button>
                        </dd>
                    </div>
                    <div class="rounded-md border border-base-content/10 p-2">
                        <dt class="text-[10px] font-semibold uppercase text-base-content/60">EMR</dt>
                        <dd class="mt-0.5 font-mono">{{ $row['emr'] !== 'N/A' ? str_replace('%', '', $row['emr']) : '—' }}</dd>
                    </div>
                    <div class="rounded-md border border-base-content/10 p-2">
                        <dt class="text-[10px] font-semibold uppercase text-base-content/60">GMR</dt>
                        <dd class="mt-0.5 font-mono font-semibold">
                            <button type="button" class="cursor-pointer underline underline-offset-2" data-dashboard-open="dashboard-gmr-{{ $row['id'] }}">{{ $formatPercentage($row['gmr']) }}</button>
                        </dd>
                    </div>
                </dl>

                <div class="space-y-2">
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-base-content/70">Trial results</h2>
                    @for ($trialNumber = 1; $trialNumber <= 3; $trialNumber++)
                        @php
                            $detailType = match ($trialNumber) {
                                1 => 'amr',
                                2 => 'pmr',
                                default => 'gmr',
                            };
                            $detailButtonColor = match ($detailType) {
                                'amr' => 'btn-primary',
                                'pmr' => 'btn-secondary',
                                default => 'btn-info',
                            };
                        @endphp
                        <div class="rounded-md border border-base-content/15 p-2.5">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <h3 class="text-sm font-semibold">Trial {{ $trialNumber }}</h3>
                                <button type="button" class="btn btn-outline {{ $detailButtonColor }} btn-xs min-h-7 px-2 text-xs" data-dashboard-open="dashboard-{{ $detailType }}-{{ $row['id'] }}">{{ strtoupper($detailType) }} details</button>
                            </div>
                            <dl class="grid grid-cols-2 gap-2 text-sm">
                                <div>
                                    <dt class="text-[10px] font-semibold uppercase text-base-content/60">Test Milling Trial Rate</dt>
                                    <dd class="mt-0.5 font-mono">{{ $formatTrialRate($row['amr_trial_rates'][$trialNumber] ?? null) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] font-semibold uppercase text-base-content/60">Laboratory Trial Rate</dt>
                                    <dd class="mt-0.5 font-mono">{{ $formatTrialRate($row['pmr_trial_rates'][$trialNumber] ?? null) }}</dd>
                                </div>
                            </dl>
                        </div>
                    @endfor
                </div>
            </div>
        </details>
    @empty
        <p class="rounded-lg border border-base-content/30 bg-base-100 px-4 py-8 text-center text-sm text-base-content">No records found for the selected filters.</p>
    @endforelse
</section>

<section class="hidden overflow-hidden border border-base-content/30 bg-base-100 text-base-content 2xl:block">
    <div class="overflow-x-auto">
        <table class="table table-sm table-fixed min-w-[90rem] border-collapse text-xs">
            <thead>
                <tr class="bg-base-200/60 text-center font-semibold uppercase text-base-content">
                    <th class="w-12 border border-base-content/40">No.</th>
                    <th class="w-44 max-w-44 border border-base-content/40">Warehouse</th>
                    <th class="border border-base-content/40">Pile No.</th>
                    <th class="border border-base-content/40">Variety</th>
                    <th class="border border-base-content/40">Purity</th>
                    <th class="w-28 max-w-28 whitespace-normal leading-tight border border-base-content/40">Pile Volume (bags)</th>
                    <th class="w-14 max-w-14 border border-base-content/40">Trial</th>
                    <th class="w-28 max-w-28 whitespace-normal leading-tight border border-base-content/40">Test Milling Trial Rate</th>
                    <th class="w-28 max-w-28 whitespace-normal leading-tight border border-base-content/40">Laboratory Trial Rate</th>
                    <th class="border border-base-content/40">AMR (%)</th>
                    <th class="border border-base-content/40">PMR (%)</th>
                    <th class="border border-base-content/40">EMR (%)</th>
                    <th class="border border-base-content/40">GMR (%)</th>
                    <th class="border border-base-content/40">Details</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @for ($trialNumber = 1; $trialNumber <= 3; $trialNumber++)
                        <tr class="text-center hover:bg-base-200/30">
                            @if ($trialNumber === 1)
                                <td rowspan="3" class="w-12 align-middle border border-base-content/30 font-mono">{{ $loop->iteration }}</td>
                                <td rowspan="3" class="w-44 max-w-44 align-middle border border-base-content/30 whitespace-normal break-words text-start font-medium">{{ $row['warehouse'] }}</td>
                                <td rowspan="3" class="align-middle border border-base-content/30 font-semibold">{{ $row['pile'] }}<span class="block text-[10px] font-normal text-base-content/60">Cycle {{ $row['cycle_number'] ?? 1 }}</span>@if($row['is_gmr_voided'] ?? false) <span class="badge badge-soft badge-error mt-1">GMR Invalid</span> @endif</td>
                                <td rowspan="3" class="align-middle border border-base-content/30">{{ $row['variety'] ?? '—' }}</td>
                                <td rowspan="3" class="align-middle border border-base-content/30 font-mono">{{ $row['purity'] !== null ? number_format((float) $row['purity'], 2).'%' : '—' }}</td>
                                <td rowspan="3" class="w-28 max-w-28 align-middle border border-base-content/30 whitespace-nowrap text-end font-mono">{{ $row['volume_bags'] !== null ? number_format((float) $row['volume_bags'], 3) : '—' }}</td>
                            @endif
                            <td class="w-14 max-w-14 border border-base-content/30 py-0.5 font-semibold">{{ $trialNumber }}</td>
                            <td class="w-28 max-w-28 border border-base-content/30 py-0.5 whitespace-nowrap font-mono">{{ $formatTrialRate($row['amr_trial_rates'][$trialNumber] ?? null) }}</td>
                            <td class="w-28 max-w-28 border border-base-content/30 py-0.5 whitespace-nowrap font-mono">{{ $formatTrialRate($row['pmr_trial_rates'][$trialNumber] ?? null) }}</td>
                            @if ($trialNumber === 1)
                                <td rowspan="3" class="align-middle border border-base-content/30 font-mono">
                                    <button type="button" class="cursor-pointer underline underline-offset-2" data-dashboard-open="dashboard-amr-{{ $row['id'] }}">{{ $formatPercentage($row['amr']) }}</button>
                                </td>
                                <td rowspan="3" class="align-middle border border-base-content/30 font-mono">
                                    <button type="button" class="cursor-pointer underline underline-offset-2" data-dashboard-open="dashboard-pmr-{{ $row['id'] }}">{{ $formatPercentage($row['pmr']) }}</button>
                                </td>
                                <td rowspan="3" class="align-middle border border-base-content/30 font-mono">{{ $row['emr'] !== 'N/A' ? str_replace('%', '', $row['emr']) : '—' }}</td>
                                <td rowspan="3" class="align-middle border border-base-content/30 font-mono font-semibold">
                                    <button type="button" class="cursor-pointer underline underline-offset-2" data-dashboard-open="dashboard-gmr-{{ $row['id'] }}">{{ $formatPercentage($row['gmr']) }}</button>
                                </td>
                            @endif
                            <td class="border border-base-content/30 py-0.5">
                                @php
                                    $detailType = match ($trialNumber) {
                                        1 => 'amr',
                                        2 => 'pmr',
                                        default => 'gmr',
                                    };
                                    $detailLabel = strtoupper($detailType);
                                    $detailButtonColor = match ($detailType) {
                                        'amr' => 'btn-primary',
                                        'pmr' => 'btn-secondary',
                                        default => 'btn-info',
                                    };
                                @endphp
                                <button type="button" class="btn btn-outline {{ $detailButtonColor }} btn-xs h-5 min-h-5 px-1.5 text-[10px] leading-none font-semibold" data-dashboard-open="dashboard-{{ $detailType }}-{{ $row['id'] }}">{{ $detailLabel }}</button>
                            </td>
                        </tr>
                    @endfor
                @empty
                    <tr>
                        <td colspan="14" class="border border-base-content/30 py-8 text-center text-sm">No records found for the selected filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@foreach ($rows as $row)
    @php $amrModal = $row['amr_modal']; @endphp
    <x-reports.amr-calculation-modal
        :modal-id="$amrModal['modal_id']"
        :records="$amrModal['records']"
        :calculation="$amrModal['calculation']"
        :pile="$amrModal['pile']"
        :first-record="$amrModal['first_record']"
        :warehouse-name="$amrModal['warehouse_name']"
        :pile-number="$amrModal['pile_number']"
        :variety="$amrModal['variety']"
        :amr-rate-value="$amrModal['amr_rate']"
        :pmr-rate-value="$amrModal['pmr_rate']"
        :reestablishment="$amrModal['reestablishment']"
        :has-amr-trials="$amrModal['has_amr_trials']"
    />
    @php $pmrModal = $row['pmr_modal']; @endphp
    <x-reports.pmr-calculation-modal
        :modal-id="$pmrModal['modal_id']"
        :calculation="$pmrModal['calculation']"
        :pile="$pmrModal['pile']"
        :first-record="$pmrModal['first_record']"
        :warehouse-name="$pmrModal['warehouse_name']"
        :pile-number="$pmrModal['pile_number']"
        :variety="$pmrModal['variety']"
        :amr-rate-value="$pmrModal['amr_rate']"
        :pmr-rate-value="$pmrModal['pmr_rate']"
        :reestablishment="$pmrModal['reestablishment']"
        :has-pmr-trials="$pmrModal['has_pmr_trials']"
    />
    @foreach (['gmr' => 'GMR Report Details'] as $reportType => $title)
        <div id="dashboard-{{ $reportType }}-{{ $row['id'] }}" class="fixed inset-0 z-50 hidden items-center justify-center overflow-y-auto bg-black/60 p-4" role="dialog" aria-modal="true" aria-labelledby="dashboard-{{ $reportType }}-{{ $row['id'] }}-title">
            <section class="w-full max-w-2xl rounded-xl bg-base-100 p-5 text-base-content shadow-2xl">
                <div class="flex items-start justify-between gap-4 border-b border-base-content/10 pb-3">
                    <div>
                        <h2 id="dashboard-{{ $reportType }}-{{ $row['id'] }}-title" class="text-lg font-semibold">{{ $title }}</h2>
                        <p class="mt-1 text-sm">{{ $row['branch'] }} · {{ $row['warehouse'] }} · Pile {{ $row['pile'] }}</p>
                    </div>
                    <button type="button" class="btn btn-circle btn-ghost btn-sm" data-dashboard-close aria-label="Close dialog">&times;</button>
                </div>

                <div class="mt-4 space-y-3 text-sm">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-lg bg-base-200 p-3"><span class="block text-xs font-semibold uppercase">AMR</span><span class="mt-1 block font-mono text-lg font-bold">{{ $formatPercentage($row['amr']) }}</span></div>
                        <div class="rounded-lg bg-base-200 p-3"><span class="block text-xs font-semibold uppercase">PMR</span><span class="mt-1 block font-mono text-lg font-bold">{{ $formatPercentage($row['pmr']) }}</span></div>
                    </div>
                    <div class="rounded-lg border border-secondary/30 bg-secondary/10 p-4">
                        <p class="font-semibold">GMR = (AMR + PMR) / 2</p>
                        <p class="mt-2 font-mono">({{ $formatPercentage($row['amr']) }} + {{ $formatPercentage($row['pmr']) }}) / 2</p>
                        <p class="mt-2 text-xl font-bold">GMR = {{ $formatPercentage($row['gmr']) }}</p>
                    </div>
                    <div class="flex items-center justify-between rounded-lg border border-base-content/10 p-3">
                        <span class="font-semibold">EMR reference range</span>
                        <span class="font-mono">{{ $row['emr'] !== 'N/A' ? str_replace('%', '', $row['emr']) : '—' }}</span>
                    </div>
                    <p class="text-base-content/70">{{ $row['gate_message'] }}</p>
                </div>
            </section>
        </div>
    @endforeach
@endforeach

<script>
    document.addEventListener('click', function (event) {
        const openButton = event.target.closest('[data-dashboard-open]');
        const closeButton = event.target.closest('[data-dashboard-close], [data-close-modal]');

        if (openButton) {
            const dialog = document.getElementById(openButton.dataset.dashboardOpen);
            dialog?.classList.remove('hidden');
            dialog?.classList.add('flex');
            dialog?.querySelector('[data-dashboard-close], [data-close-modal]')?.focus();
        }

        if (closeButton) {
            const modalId = closeButton.dataset.closeModal;
            const dialog = modalId
                ? document.getElementById(modalId)
                : closeButton.closest('[role="dialog"]');
            dialog?.classList.add('hidden');
            dialog?.classList.remove('flex');
            return;
        }

        if (event.target.matches('[role="dialog"]') && !event.target.classList.contains('amr-modal') && !event.target.classList.contains('pmr-modal')) {
            event.target.classList.add('hidden');
            event.target.classList.remove('flex');
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            document.querySelectorAll('[id^="dashboard-"][role="dialog"]:not(.hidden)').forEach(function (dialog) {
                if (dialog.classList.contains('amr-modal') || dialog.classList.contains('pmr-modal')) {
                    return;
                }

                dialog.classList.add('hidden');
                dialog.classList.remove('flex');
            });
        }
    });
</script>
@endsection
