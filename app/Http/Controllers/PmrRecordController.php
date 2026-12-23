<?php

namespace App\Http\Controllers;

use App\Models\AmrCalculation;
use App\Models\AmrRecord;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Pile;
use App\Models\PmrRecord;
use App\Models\ReportColumnSetting;
use App\Models\Warehouse;
use App\Services\PmrCalculationService;
use App\Services\PmrExportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PmrRecordController extends Controller
{
    public function __construct(
        protected PmrCalculationService $calculationService,
        protected PmrExportService $exportService,
    ) {}

    /**
     * Display the PMR report.
     */
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $groups = $this->getRecordGroups($filters);
        $user = $request->user();
        $isBranchRestricted = (bool) $user?->isBranchRestricted();

        return view('reports.pmr', [
            'branches' => Branch::query()
                ->when($isBranchRestricted, fn ($query) => $query->whereKey($user->branch_id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'warehouses' => Warehouse::query()
                ->when(
                    $filters['branch_id'],
                    fn ($query, $branchId) => $query->where(
                        'branch_id',
                        $branchId,
                    ),
                )
                ->orderBy('name')
                ->get(['id', 'branch_id', 'name']),
            'filters' => $filters,
            'recordGroups' => $groups,
            'testMillingPiles' => $groups
                ->map(fn ($group) => is_array($group) ? ($group['pile'] ?? null) : null)
                ->filter()
                ->filter(fn ($pile) => $pile->volume_kg === null || (float) $pile->volume_kg >= 50000)
                ->unique('id')
                ->values(),
            'visibleColumns' => ReportColumnSetting::forReport('pmr'),
        ]);
    }

    /**
     * Export the filtered PMR report as Excel.
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $groups = $this->getRecordGroups($filters);
        $this->logExport($request, 'excel');

        $filterNames = [
            'branch' => $filters['branch_id'] ? Branch::find($filters['branch_id'])?->name : 'All Branches',
            'warehouse' => $filters['warehouse_id'] ? Warehouse::find($filters['warehouse_id'])?->name : 'All Warehouses',
            'gmr_status' => $this->gmrFilterLabel($filters['gmr_filter']),
        ];

        return $this->exportService->exportExcel(
            $groups,
            $filterNames,
            ReportColumnSetting::forExport('pmr', $request->query('visible_columns')),
        );
    }

    /**
     * Download the filtered PMR report as PDF.
     */
    public function exportPdf(Request $request): Response
    {
        $filters = $this->filters($request);
        $groups = $this->getRecordGroups($filters);
        $this->logExport($request, 'pdf');

        $filterNames = [
            'branch' => $filters['branch_id'] ? Branch::find($filters['branch_id'])?->name : 'All Branches',
            'warehouse' => $filters['warehouse_id'] ? Warehouse::find($filters['warehouse_id'])?->name : 'All Warehouses',
            'gmr_status' => $this->gmrFilterLabel($filters['gmr_filter']),
        ];

        return $this->exportService->exportPdf(
            $groups,
            $filterNames,
            ReportColumnSetting::forExport('pmr', $request->query('visible_columns')),
        );
    }

    public function exportPileBreakdownPdf(Request $request, Pile $pile): Response
    {
        $group = $this->findBreakdownGroup($request, $pile);

        return $this->exportService->exportBreakdownPdf($group);
    }

    public function exportStandaloneBreakdownPdf(Request $request, PmrRecord $record): Response
    {
        $group = $this->findBreakdownGroup($request, record: $record);

        return $this->exportService->exportBreakdownPdf($group);
    }

    /**
     * @return array<string, mixed>
     */
    private function findBreakdownGroup(Request $request, ?Pile $pile = null, ?PmrRecord $record = null): array
    {
        $user = $request->user();
        $groups = $this->getRecordGroups([
            'branch_id' => $user->isBranchRestricted() ? (int) $user->branch_id : null,
            'warehouse_id' => null,
            'gmr_filter' => 'all',
        ]);

        $group = $groups->first(function (array $group) use ($pile, $record): bool {
            if ($pile !== null) {
                return $group['pile']?->is($pile) ?? false;
            }

            return $group['pile'] === null && $group['records']->contains(
                fn (PmrRecord $groupRecord): bool => $groupRecord->is($record),
            );
        });

        abort_if($group === null, 404);

        return $group;
    }

    private function logExport(Request $request, string $format): void
    {
        AuditLog::create([
            'module' => 'pmr',
            'action' => 'PMR_EXPORTED',
            'description' => "PMR report exported as {$format}",
            'ip_address' => $request->ip(),
            'metadata' => [
                'format' => $format,
                'branch_id' => $request->integer('branch_id') ?: null,
                'warehouse_id' => $request->integer('warehouse_id') ?: null,
            ],
        ]);
    }

    /**
     * Build the collection of record groups for PMR.
     *
     * @param  array{branch_id: ?int, warehouse_id: ?int, gmr_filter: string}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function getRecordGroups(array $filters): Collection
    {
        $filterWarehouseNames = Warehouse::query()
            ->when(
                $filters['branch_id'],
                fn ($query, $branchId) => $query->where('branch_id', $branchId),
            )
            ->when(
                $filters['warehouse_id'],
                fn ($query, $warehouseId) => $query->whereKey($warehouseId),
            )
            ->pluck('name');
        $hasFilters =
            $filters['branch_id'] !== null || $filters['warehouse_id'] !== null;

        // 1. Fetch all master piles that have PMR records, AMR records, or shared pile details
        $piles = Pile::query()
            ->with([
                'warehouse.branch',
                'pmrRecords' => fn ($query) => $query->orderBy('trial_number'),
                'pmrCalculation',
                'amrCalculation',
                'amrRecords' => fn ($query) => $query->orderBy('trial_number'),
            ])
            ->where(function ($query) {
                $query
                    ->whereHas('pmrRecords')
                    ->orWhereHas('amrRecords')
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
                    'pending' => $query->whereNull('gmr_status')->withPendingPmr(),
                    'submitted' => $query->where('gmr_status', 'submitted'),
                    'approved' => $query->where('gmr_status', 'approved'),
                    default => $query->whereNull('gmr_status'),
                };
            })
            ->orderBy('branch_id')
            ->orderBy('warehouse_id')
            ->orderBy('pile_number')
            ->orderBy('number')
            ->get();

        $groups = collect();

        foreach ($piles as $pile) {
            $records = $pile->pmrRecords;
            $hasRecords = $records->isNotEmpty();

            if ($hasRecords) {
                $latestConduct = $records->max('conduct_number');
                $latestRecords = $records->filter(
                    fn ($record): bool => (int) $record->conduct_number === (int) $latestConduct,
                );
                $shouldPreviewCurrentConduct = $pile->pmr_status !== 'recommended';
                $calc = $shouldPreviewCurrentConduct
                    ? $this->calculationService->calculate($latestRecords)
                    : $this->calculationService->calculateForGroup(
                        $records,
                        'pile:'.$pile->id,
                    );
                $rates = $records
                    ->filter(
                        fn (
                            PmrRecord $record,
                        ): bool => $record->included_in_computation &&
                            $record->status === 'RECOMMENDED',
                    )
                    ->map(fn (PmrRecord $r) => (float) $r->recovery_rate_percentage)
                    ->filter(fn ($rate): bool => $rate > 0)
                    ->values();
                // When no trials are RECOMMENDED yet (the usual case for freshly
                // encoded data), leave $mean null so the report view falls back
                // to the calculation result's computed mean — matching the AMR
                // report behaviour.
                $mean = $rates->isNotEmpty() ? $rates->avg() : null;
                $stdDev = $mean !== null
                    ? $this->sampleStandardDeviation($rates->all(), (float) $mean)
                    : null;
            } else {
                $calc = $this->calculationService->calculate([]);
                $mean = null;
                $stdDev = null;
            }

            // Determine AMR rate for re-establishment comparison
            $amrRate = null;
            if ($pile->amrCalculation?->amr_rate !== null) {
                $amrRate = (float) $pile->amrCalculation->amr_rate;
            } elseif ($pile->amrRecords->isNotEmpty()) {
                $recommendedAmr = $pile->amrRecords
                    ->filter(
                        fn (
                            AmrRecord $record,
                        ): bool => $record->included_in_computation &&
                            $record->status === 'RECOMMENDED',
                    );

                $targetAmrRecords = $recommendedAmr->isNotEmpty() ? $recommendedAmr : $pile->amrRecords;

                $validAmrRecoveries = $targetAmrRecords
                    ->filter(fn (AmrRecord $r) => (float) $r->palay_input_kg > 0)
                    ->map(
                        fn (
                            AmrRecord $r,
                        ) => (float) $r->milling_recovery_percentage,
                    );

                $amrRate = $validAmrRecoveries->isNotEmpty()
                    ? (float) $validAmrRecoveries->avg()
                    : null;
            }

            $firstRecord = $records->first() ?? $pile->amrRecords->first();

            $groups->push([
                'pile' => $pile,
                'records' => $hasRecords ? $latestRecords : collect(),
                'all_records' => $records,
                'conduct_number' => $latestConduct ?? 1,
                'calculation' => $calc,
                'mean' => $mean,
                'standard_deviation' => $stdDev,
                'amr_rate' => $amrRate,
                'branch_name' => $pile->warehouse?->branch?->name ?? '—',
                'warehouse_name' => $pile->warehouse?->name ??
                    ($firstRecord?->warehouse_name ?? '—'),
                'pile_number' => $pile->pile_number ??
                    ($pile->number ?? ($firstRecord?->pile_number ?? '—')),
                'variety' => $pile->variety ?? ($firstRecord?->variety ?? '—'),
                'purity' => $pile->purity ?? ($firstRecord?->purity ?? 0),
                'mc' => $pile->mc ?? ($firstRecord?->mc ?? 0),
                'quality' => $pile->quality ?? ($firstRecord?->quality ?? ''),
                'aged_months' => $pile->aged_months ?? ($firstRecord?->aged_months ?? 0),
                'volume_kg' => $pile->volume_kg ?? ($firstRecord?->volume_kg ?? 0),
            ]);
        }

        // 2. Also fetch any standalone PMR records without a pile_id (for historical legacy data)
        $standaloneRecords = $filters['gmr_filter'] === 'all' ? PmrRecord::query()
            ->whereNull('pile_id')
            ->when(
                $hasFilters,
                fn ($query) => $query->whereIn(
                    'warehouse_name',
                    $filterWarehouseNames,
                ),
            )
            ->orderBy('warehouse_name')
            ->orderBy('pile_number')
            ->orderBy('trial_number')
            ->get()
            ->groupBy(
                fn (PmrRecord $record): string => implode('|', [
                    $record->warehouse_name,
                    $record->pile_number,
                    $record->variety,
                    $record->purity,
                    $record->mc,
                    $record->quality,
                    $record->aged_months,
                    $record->volume_kg,
                ]),
            ) : collect();

        foreach ($standaloneRecords as $key => $standaloneGroup) {
            $calc = $this->calculationService->calculateForGroup(
                $standaloneGroup,
                $key,
            );
            $rates = $standaloneGroup
                ->map(fn (PmrRecord $r) => (float) $r->recovery_rate_percentage)
                ->filter(fn ($rate): bool => $rate > 0)
                ->values();
            $mean = $rates->isNotEmpty() ? $rates->avg() : null;
            $stdDev = $mean !== null
                ? $this->sampleStandardDeviation($rates->all(), (float) $mean)
                : null;
            $firstRecord = $standaloneGroup->first();

            $amrRate = null;
            if ($firstRecord) {
                $matchingAmr = AmrCalculation::query()
                    ->whereHas('pile', function ($query) use ($firstRecord) {
                        $query
                            ->where('number', $firstRecord->pile_number)
                            ->whereHas(
                                'warehouse',
                                fn ($w) => $w->where(
                                    'name',
                                    $firstRecord->warehouse_name,
                                ),
                            );
                    })
                    ->latest('calculated_at')
                    ->first();

                if ($matchingAmr?->amr_rate !== null) {
                    $amrRate = (float) $matchingAmr->amr_rate;
                } else {
                    $matchingRecords = AmrRecord::query()
                        ->where('warehouse_name', $firstRecord->warehouse_name)
                        ->where('pile_number', $firstRecord->pile_number)
                        ->get();

                    if ($matchingRecords->isNotEmpty()) {
                        $validRecoveries = $matchingRecords
                            ->filter(
                                fn (AmrRecord $r) => (float) $r->milling_recovery_percentage > 0,
                            )
                            ->map(
                                fn (
                                    AmrRecord $r,
                                ) => (float) $r->milling_recovery_percentage,
                            );

                        $amrRate = $validRecoveries->isNotEmpty()
                            ? (float) $validRecoveries->avg()
                            : null;
                    }
                }
            }

            $groups->push([
                'pile' => null,
                'records' => $standaloneGroup,
                'calculation' => $calc,
                'mean' => $mean,
                'standard_deviation' => $stdDev,
                'amr_rate' => $amrRate,
                'branch_name' => '—',
                'warehouse_name' => $firstRecord?->warehouse_name ?? '—',
                'pile_number' => $firstRecord?->pile_number ?? '—',
                'variety' => $firstRecord?->variety ?? '—',
                'purity' => $firstRecord?->purity ?? 0,
                'mc' => $firstRecord?->mc ?? 0,
                'quality' => $firstRecord?->quality ?? '',
                'aged_months' => $firstRecord?->aged_months ?? 0,
                'volume_kg' => $firstRecord?->volume_kg ?? 0,
            ]);
        }

        return $groups;
    }

    /**
     * @param  array<int, float|int>  $values
     */
    private function sampleStandardDeviation(array $values, float $mean): ?float
    {
        $count = count($values);
        if ($count < 2) {
            return null;
        }

        $variance =
            array_sum(
                array_map(
                    fn ($val): float|int => pow(((float) $val) - $mean, 2),
                    $values,
                ),
            ) /
            ($count - 1);

        return round(sqrt($variance), 4);
    }

    /**
     * @return array{branch_id: ?int, warehouse_id: ?int, gmr_filter: string}
     */
    private function filters(Request $request): array
    {
        $user = $request->user();
        $branchId = ($user?->isBranchRestricted())
            ? (int) $user->branch_id
            : ($request->integer('branch_id') ?: null);

        return [
            'branch_id' => $branchId,
            'warehouse_id' => $request->integer('warehouse_id') ?: null,
            'gmr_filter' => in_array($request->input('gmr_filter'), ['ongoing', 'pending', 'submitted', 'approved', 'all'], true)
                ? $request->input('gmr_filter')
                : 'ongoing',
        ];
    }

    private function gmrFilterLabel(string $filter): string
    {
        return match ($filter) {
            'pending' => 'Pending',
            'submitted' => 'Submitted to CO',
            'approved' => 'Approved by CO',
            'all' => 'All',
            default => 'Ongoing',
        };
    }
}
