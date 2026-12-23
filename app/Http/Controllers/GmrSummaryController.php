<?php

namespace App\Http\Controllers;

use App\Models\AmrRecord;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Pile;
use App\Models\Warehouse;
use App\Services\AmrCalculationService;
use App\Services\EmrGmrGateService;
use App\Services\GmrSummaryExportService;
use App\Services\PmrCalculationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GmrSummaryController extends Controller
{
    public function __construct(
        protected EmrGmrGateService $gateService,
        protected GmrSummaryExportService $exportService,
        protected AmrCalculationService $amrCalculationService,
        protected PmrCalculationService $pmrCalculationService,
    ) {}

    /**
     * Display the main dashboard with the filtered pile-level recovery data.
     */
    public function dashboard(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user?->hasRole('VIEWER')) {
            return redirect()->route('amr.index');
        }

        $isBranchRestricted = (bool) $user?->isBranchRestricted();
        $filters = $this->filters($request, includePending: true);
        $warehouses = Warehouse::query()
            ->when($filters['branch_id'], fn ($query, $branchId) => $query->where('branch_id', $branchId))
            ->orderBy('name')
            ->get(['id', 'branch_id', 'name']);

        return view('home', [
            'branches' => Branch::query()
                ->when($isBranchRestricted, fn ($query) => $query->whereKey($user->branch_id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'warehouses' => $warehouses,
            'filters' => $filters,
            'rows' => $this->rows($filters, true),
            'isBranchRestricted' => $isBranchRestricted,
        ]);
    }

    /**
     * Display the GMR summary dashboard.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $isBranchRestricted = (bool) $user?->isBranchRestricted();
        $filters = $this->filters($request);
        $rows = $this->rows($filters);
        $warehouses = Warehouse::query()
            ->when(
                $filters['branch_id'],
                fn ($query, $branchId) => $query->where(
                    'branch_id',
                    $branchId,
                ),
            )
            ->orderBy('name')
            ->get(['id', 'branch_id', 'name']);

        return view('reports.gmr-summary', [
            'branches' => Branch::query()
                ->when($isBranchRestricted, fn ($query) => $query->whereKey($user->branch_id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'warehouses' => $warehouses,
            'filters' => $filters,
            'rows' => $rows,
            'summary' => $this->summary($rows),
            'total_warehouses' => $warehouses->count(),
        ]);
    }

    /**
     * Export the filtered GMR summary as Excel.
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $rows = $this->rows($filters);

        AuditLog::create([
            'module' => 'gmr',
            'action' => 'GMR_SUMMARY_EXPORTED',
            'description' => 'GMR summary dashboard exported as excel',
            'ip_address' => $request->ip(),
            'metadata' => [
                'format' => 'excel',
                'branch_id' => $filters['branch_id'],
                'warehouse_id' => $filters['warehouse_id'],
                'gmr_filter' => $filters['gmr_filter'],
            ],
        ]);

        $filterNames = [
            'branch' => $filters['branch_id'] ? Branch::find($filters['branch_id'])?->name : 'All Branches',
            'warehouse' => $filters['warehouse_id'] ? Warehouse::find($filters['warehouse_id'])?->name : 'All Warehouses',
            'gmr_status' => $this->gmrFilterLabel($filters['gmr_filter']),
        ];

        return $this->exportService->exportExcel($rows, $filterNames);
    }

    /**
     * @param  array{branch_id: ?int, warehouse_id: ?int, gmr_filter: string}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(array $filters, bool $includeDashboardDetails = false): Collection
    {
        return Pile::query()
            ->with([
                'branch:id,name',
                'warehouse:id,branch_id,name',
                'warehouse.branch:id,name',
                'amrCalculation',
                'pmrCalculation',
                'amrRecords',
                'pmrRecords',
                'gmrApprovalPile',
            ])
            ->where(function ($query): void {
                $query
                    ->whereHas('amrRecords')
                    ->orWhereHas('pmrRecords')
                    ->orWhereNotNull('variety');
            })
            ->when($filters['branch_id'], function ($query, $branchId): void {
                $query->where(function ($branchQuery) use ($branchId): void {
                    $branchQuery
                        ->where('branch_id', $branchId)
                        ->orWhereHas(
                            'warehouse',
                            fn ($warehouseQuery) => $warehouseQuery->where(
                                'branch_id',
                                $branchId,
                            ),
                        );
                });
            })
            ->when(
                $filters['warehouse_id'],
                fn ($query, $warehouseId) => $query->where(
                    'warehouse_id',
                    $warehouseId,
                ),
            )
            ->when($filters['gmr_filter'] !== 'all', function ($query) use ($filters): void {
                match ($filters['gmr_filter']) {
                    'pending' => $query->whereNull('gmr_status')->where(
                        fn ($pending) => $pending->withPendingAmr()->orWhere(fn ($pmr) => $pmr->withPendingPmr()),
                    ),
                    'submitted' => $query->where('gmr_status', 'submitted'),
                    'approved' => $query->where('gmr_status', 'approved'),
                    default => $query->whereNull('gmr_status'),
                };
            })
            ->orderBy('branch_id')
            ->orderBy('warehouse_id')
            ->orderBy('pile_number')
            ->orderBy('number')
            ->get()
            ->map(fn (Pile $pile): array => $this->mapPile($pile, $includeDashboardDetails))
            ->values();
    }

    /**
     * @return array{branch_id: ?int, warehouse_id: ?int, gmr_filter: string}
     */
    private function filters(Request $request, bool $includePending = false): array
    {
        $user = $request->user();
        $gmrFilters = ['ongoing', 'submitted', 'approved', 'all'];
        if ($includePending) {
            $gmrFilters[] = 'pending';
        }

        return [
            'branch_id' => $user?->isBranchRestricted()
                ? (int) $user->branch_id
                : ($request->integer('branch_id') ?: null),
            'warehouse_id' => $request->integer('warehouse_id') ?: null,
            'gmr_filter' => in_array($request->input('gmr_filter'), $gmrFilters, true)
                ? $request->input('gmr_filter')
                : 'ongoing',
        ];
    }

    private function gmrFilterLabel(string $filter): string
    {
        return match ($filter) {
            'submitted' => 'Submitted to CO',
            'approved' => 'Approved by CO',
            'all' => 'All',
            default => 'Ongoing',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function mapPile(Pile $pile, bool $includeDashboardDetails = false): array
    {
        $gate = $this->gateService->evaluateGate($pile);
        $amrTrialRates = $this->trialRates($pile->amrRecords, 'milling_recovery_percentage');
        $pmrTrialRates = $this->trialRates($pile->pmrRecords, 'recovery_rate_percentage');

        if (! $gate['can_compute']) {
            return [
                'id' => $pile->id,
                'branch_id' => $pile->branch_id ?? $pile->warehouse?->branch_id,
                'branch' => $pile->branch?->name ??
                    ($pile->warehouse?->branch?->name ?? '—'),
                'warehouse' => $pile->warehouse?->name ?? '—',
                'pile' => $pile->pile_number ?? ($pile->number ?? '—'),
                'cycle_number' => $pile->cycle_number,
                'is_gmr_voided' => $pile->isGmrVoided(),
                'variety' => $pile->variety ?? '—',
                'purity' => $pile->purity,
                'age' => $pile->aged_months,
                'volume' => $pile->volume_kg,
                'volume_bags' => $pile->volume_kg !== null
                        ? round((float) $pile->volume_kg / 50, 3)
                        : null,
                'volume_after_test_milling_bags' => Pile::calculateVolumeAfterTestMillingBags(
                    $pile->volume_kg,
                    $pile->test_milling_volume_kg,
                ),
                'quality' => ! empty($pile->quality) ? strtoupper($pile->quality) : 'GQA',
                'amr' => null,
                'pmr' => null,
                'amr_trial_rates' => $amrTrialRates,
                'pmr_trial_rates' => $pmrTrialRates,
                'emr' => 'N/A',
                'gmr' => null,
                'gmr_status' => $pile->gmr_status,
                'approved_gmr' => $pile->finalGmr(),
                'status' => $gate['status'],
                'can_compute' => false,
                'gate_message' => $gate['gate_message'],
                'review_reasons' => [$gate['gate_message']],
                'amr_modal' => $includeDashboardDetails
                    ? $this->amrModalData($pile, null)
                    : null,
                'pmr_modal' => $includeDashboardDetails
                    ? $this->pmrModalData($pile)
                    : null,
            ];
        }

        $amr = $gate['amr_rate'];
        $pmr = $gate['pmr_rate'];
        $gmr = $gate['gmr'];
        $emr = $gate['emr_display'];

        $reviewReasons = [];

        if ($amr !== null && $amr <= 60) {
            $reviewReasons[] = 'AMR is 60% or lower';
        }

        if ($gmr !== null && $gmr <= 60) {
            array_unshift($reviewReasons, 'GMR is 60% or lower');
        }

        if ($amr !== null && $pmr !== null && $pmr < $amr) {
            $reviewReasons[] = 'PMR is below AMR';
        }

        if ($amr !== null && $pmr !== null && $pmr > $amr + 3) {
            $reviewReasons[] = 'PMR is more than 3 points above AMR';
        }

        $status =
            $gmr <= 60
                ? 'Re-establish'
                : ($reviewReasons === []
                    ? 'Validated'
                    : 'Review');

        return [
            'id' => $pile->id,
            'branch_id' => $pile->branch_id ?? $pile->warehouse?->branch_id,
            'branch' => $pile->branch?->name ??
                ($pile->warehouse?->branch?->name ?? '—'),
            'warehouse' => $pile->warehouse?->name ?? '—',
            'pile' => $pile->pile_number ?? ($pile->number ?? '—'),
            'cycle_number' => $pile->cycle_number,
            'is_gmr_voided' => $pile->isGmrVoided(),
            'variety' => $pile->variety ?? '—',
            'purity' => $pile->purity,
            'age' => $pile->aged_months,
            'volume' => $pile->volume_kg,
            'volume_bags' => $pile->volume_kg !== null
                    ? round((float) $pile->volume_kg / 50, 3)
                    : null,
            'volume_after_test_milling_bags' => Pile::calculateVolumeAfterTestMillingBags(
                $pile->volume_kg,
                $pile->test_milling_volume_kg,
            ),
            'quality' => ! empty($pile->quality) ? strtoupper($pile->quality) : 'GQA',
            'amr' => $amr,
            'pmr' => $pmr,
            'amr_trial_rates' => $amrTrialRates,
            'pmr_trial_rates' => $pmrTrialRates,
            'emr' => $emr,
            'gmr' => $gmr,
            'gmr_status' => $pile->gmr_status,
            'approved_gmr' => $pile->finalGmr(),
            'status' => $status,
            'can_compute' => true,
            'gate_message' => $gate['gate_message'],
            'review_reasons' => $reviewReasons,
            'amr_modal' => $includeDashboardDetails
                ? $this->amrModalData($pile, $pmr)
                : null,
            'pmr_modal' => $includeDashboardDetails
                ? $this->pmrModalData($pile)
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function amrModalData(Pile $pile, ?float $pmrRate): array
    {
        $records = $pile->amrRecords;
        $latestConduct = $records->max('conduct_number') ?? 1;
        $latestRecords = $records->where('conduct_number', $latestConduct)->values();
        $calculation = $this->amrCalculationService->calculate($latestRecords);
        $validRecoveries = $records
            ->filter(fn ($record): bool => $record->included_in_computation && $record->status === 'RECOMMENDED')
            ->map(fn ($record): float => (float) $record->milling_recovery_percentage)
            ->filter(fn (float $rate): bool => $rate > 0);
        $mean = $validRecoveries->isNotEmpty() ? (float) $validRecoveries->avg() : null;
        $amrRate = $calculation->amrRate ?? $mean;

        return [
            'records' => $latestRecords,
            'calculation' => $calculation,
            'pile' => $pile,
            'first_record' => $latestRecords->first(),
            'warehouse_name' => $pile->warehouse?->name ?? '—',
            'pile_number' => $pile->pile_number ?? $pile->number ?? '—',
            'variety' => $pile->variety ?? '—',
            'modal_id' => 'dashboard-amr-'.$pile->id,
            'amr_rate' => $amrRate,
            'pmr_rate' => $pmrRate,
            'reestablishment' => $this->pmrCalculationService->evaluateReestablishment($pmrRate, $amrRate),
            'has_amr_trials' => $records->isNotEmpty(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pmrModalData(Pile $pile): array
    {
        $records = $pile->pmrRecords;
        $latestConduct = $records->max('conduct_number') ?? 1;
        $latestRecords = $records->where('conduct_number', $latestConduct)->values();
        $recommendedRecords = $records->filter(
            fn ($record): bool => $record->included_in_computation && $record->status === 'RECOMMENDED',
        );
        $calculationRecords = $pile->pmr_status === 'recommended' && $recommendedRecords->isNotEmpty()
            ? $recommendedRecords
            : ($pile->pmr_status === 'recommended' ? $records : $latestRecords);
        $calculation = $this->pmrCalculationService->calculate($calculationRecords);
        $recommendedRates = $recommendedRecords
            ->map(fn ($record): float => (float) $record->recovery_rate_percentage)
            ->filter(fn (float $rate): bool => $rate > 0);
        $mean = $recommendedRates->isNotEmpty() ? (float) $recommendedRates->avg() : null;
        $pmrRate = $calculation->pmrRate ?? ($latestRecords->isNotEmpty() ? $mean : null);

        $amrRate = $pile->amrCalculation?->amr_rate;
        if ($amrRate === null) {
            $amrRecords = $pile->amrRecords;
            $recommendedAmrRecords = $amrRecords->filter(
                fn ($record): bool => $record->included_in_computation && $record->status === 'RECOMMENDED',
            );
            $amrRecordsToAverage = $recommendedAmrRecords->isNotEmpty() ? $recommendedAmrRecords : $amrRecords;
            $validAmrRates = $amrRecordsToAverage
                ->filter(fn ($record): bool => (float) $record->palay_input_kg > 0)
                ->map(fn ($record): float => (float) $record->milling_recovery_percentage);
            $amrRate = $validAmrRates->isNotEmpty() ? (float) $validAmrRates->avg() : null;
        }

        return [
            'records' => $latestRecords,
            'calculation' => $calculation,
            'pile' => $pile,
            'first_record' => $latestRecords->first(),
            'warehouse_name' => $pile->warehouse?->name ?? '—',
            'pile_number' => $pile->pile_number ?? $pile->number ?? '—',
            'variety' => $pile->variety ?? '—',
            'modal_id' => 'dashboard-pmr-'.$pile->id,
            'amr_rate' => $amrRate !== null ? (float) $amrRate : null,
            'pmr_rate' => $pmrRate,
            'reestablishment' => $this->pmrCalculationService->evaluateReestablishment(
                $pmrRate,
                $amrRate !== null ? (float) $amrRate : null,
            ),
            'has_pmr_trials' => $records->isNotEmpty(),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $records
     * @return array<int, float>
     */
    private function trialRates(Collection $records, string $rateAttribute): array
    {
        if ($records->isEmpty()) {
            return [];
        }

        $latestConduct = $records->max('conduct_number') ?? 1;

        return $records
            ->where('conduct_number', $latestConduct)
            ->sortBy('trial_number')
            ->mapWithKeys(fn ($record): array => [(int) $record->trial_number => (float) $record->{$rateAttribute}])
            ->filter(fn (float $rate): bool => $rate > 0)
            ->all();
    }

    /**
     * @param  Collection<int, mixed>  $records
     */
    private function rate(
        mixed $calculatedRate,
        Collection $records,
        string $recordClass,
    ): ?float {
        if ($calculatedRate !== null) {
            return (float) $calculatedRate;
        }

        $validRates = $records
            ->filter(
                fn ($record): bool => $record->status === 'RECOMMENDED' &&
                    $record->included_in_computation,
            )
            ->filter(fn ($record): bool => (float) $record->palay_input_kg > 0 || $record->milling_recovery !== null)
            ->map(
                fn ($record): float => $recordClass === AmrRecord::class
                    ? (float) $record->milling_recovery_percentage
                    : (float) $record->recovery_rate_percentage,
            )
            ->filter(fn ($rate): bool => $rate > 0);

        return $validRates->isNotEmpty()
            ? round((float) $validRates->avg(), 2)
            : null;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function summary(Collection $rows): array
    {
        $completeRows = $rows->filter(
            fn (array $row): bool => $row['amr'] !== null &&
                $row['pmr'] !== null,
        );
        $average = static fn (string $key): ?float => $completeRows
            ->pluck($key)
            ->avg();

        $amrValues = $rows->pluck('amr')->filter(fn ($value) => $value !== null);
        $pmrValues = $rows->pluck('pmr')->filter(fn ($value) => $value !== null);
        $gmrValues = $rows->pluck('gmr')->filter(fn ($value) => $value !== null);

        $warehouseCount = $rows->pluck('warehouse')->unique()->filter(fn ($w): bool => ! empty($w) && $w !== '—')->count();

        return [
            'warehouses' => $warehouseCount,
            'total_warehouses' => $warehouseCount,
            'piles' => $rows->count(),
            'total_piles' => $rows->count(),
            'volume_bags' => $rows->sum(
                fn (array $row): float => (float) ($row['volume_bags'] ?? 0),
            ),
            'total_volume_bags' => $rows->sum(
                fn (array $row): float => (float) ($row['volume_bags'] ?? 0),
            ),
            'pmr' => $average('pmr'),
            'average_pmr' => $pmrValues->isNotEmpty()
                ? round((float) $pmrValues->avg(), 2)
                : null,
            'amr' => $average('amr'),
            'average_amr' => $amrValues->isNotEmpty()
                ? round((float) $amrValues->avg(), 2)
                : null,
            'gmr' => $average('gmr'),
            'average_gmr' => $gmrValues->isNotEmpty()
                ? round((float) $gmrValues->avg(), 2)
                : null,
            'emr_lower' => $completeRows->min('amr'),
            'emr_upper' => $completeRows->max('pmr'),
            'emr_min' => $completeRows->min('amr'),
            'emr_max' => $completeRows->max('pmr'),
        ];
    }
}
