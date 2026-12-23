<?php

namespace App\Http\Controllers;

use App\Models\AmrRecord;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Pile;
use App\Models\PmrCalculation;
use App\Models\PmrRecord;
use App\Models\ReportColumnSetting;
use App\Models\Warehouse;
use App\Services\AmrCalculationService;
use App\Services\AmrExportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AmrRecordController extends Controller
{
    public function __construct(
        protected AmrCalculationService $calculationService,
        protected AmrExportService $exportService,
    ) {}

    /**
     * Display the AMR report.
     */
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $groups = $this->getRecordGroups($filters);
        $user = $request->user();
        $isBranchRestricted = (bool) $user?->isBranchRestricted();

        return view('reports.amr', [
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
            'visibleColumns' => ReportColumnSetting::forReport('amr'),
        ]);
    }

    /**
     * Export the filtered AMR report as Excel.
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
            ReportColumnSetting::forExport('amr', $request->query('visible_columns')),
        );
    }

    /**
     * Download the filtered AMR report as PDF.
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
            ReportColumnSetting::forExport('amr', $request->query('visible_columns')),
        );
    }

    public function exportPileBreakdownPdf(Request $request, Pile $pile): Response
    {
        $group = $this->findBreakdownGroup($request, $pile);

        return $this->exportService->exportBreakdownPdf($group);
    }

    public function exportStandaloneBreakdownPdf(Request $request, AmrRecord $record): Response
    {
        $group = $this->findBreakdownGroup($request, record: $record);

        return $this->exportService->exportBreakdownPdf($group);
    }

    /**
     * @return array<string, mixed>
     */
    private function findBreakdownGroup(Request $request, ?Pile $pile = null, ?AmrRecord $record = null): array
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
                fn (AmrRecord $groupRecord): bool => $groupRecord->is($record),
            );
        });

        abort_if($group === null, 404);

        return $group;
    }

    private function logExport(Request $request, string $format): void
    {
        AuditLog::create([
            'module' => 'amr',
            'action' => 'AMR_EXPORTED',
            'description' => "AMR report exported as {$format}",
            'ip_address' => $request->ip(),
            'metadata' => [
                'format' => $format,
                'branch_id' => $request->integer('branch_id') ?: null,
                'warehouse_id' => $request->integer('warehouse_id') ?: null,
            ],
        ]);
    }

    /**
     * Build the collection of record groups for AMR.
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

        // 1. Fetch all master piles that have AMR records, PMR records, or shared pile details
        $piles = Pile::query()
            ->with([
                'warehouse.branch',
                'amrRecords' => fn ($query) => $query->orderBy('trial_number'),
                'amrCalculation',
                'pmrCalculation',
                'pmrRecords' => fn ($query) => $query->orderBy('trial_number'),
            ])
            ->where(function ($query) {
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
                    'pending' => $query->whereNull('gmr_status')->withPendingAmr(),
                    'submitted' => $query->where('gmr_status', 'submitted'),
                    'approved' => $query->where('gmr_status', 'approved'),
                    default => $query->whereNull('gmr_status'),
                };
            })
            ->orderBy('warehouse_id')
            ->orderBy('pile_number')
            ->get();

        $groups = collect();

        foreach ($piles as $pile) {
            $records = $pile->amrRecords;

            // Calculate or fetch calculation results
            if ($records->isNotEmpty()) {
                $latestConduct =
                    $records->max('conduct_number') ??
                    $records->first()->conduct_number ??
                    1;
                $latestRecords = $records->filter(
                    fn ($record): bool => (int) $record->conduct_number === (int) $latestConduct,
                );
                $shouldPreviewCurrentConduct = $pile->amr_status !== 'recommended';
                $calc = $shouldPreviewCurrentConduct
                    ? $this->calculationService->calculate($latestRecords)
                    : $this->calculationService->calculateForGroup(
                        $records,
                        'pile:'.$pile->id,
                    );
                $validRecoveries = $records
                    ->filter(
                        fn ($r): bool => $r->included_in_computation &&
                            $r->status === 'RECOMMENDED',
                    )
                    ->map(fn ($r) => (float) $r->milling_recovery_percentage)
                    ->filter(fn ($rate) => $rate > 0);
                $mean = $validRecoveries->isNotEmpty()
                    ? $validRecoveries->avg()
                    : null;
            } else {
                $calc = $this->calculationService->calculate([]);
                $mean = null;
            }

            $latestRiceMiller = $records->isNotEmpty()
                ? $latestRecords->first()?->rice_millers
                : null;

            // Determine PMR rate
            $pmrRate = null;
            if ($pile->pmrCalculation?->pmr_rate !== null) {
                $pmrRate = (float) $pile->pmrCalculation->pmr_rate;
            } elseif ($pile->pmrRecords->isNotEmpty()) {
                $validPmr = $pile->pmrRecords
                    ->filter(
                        fn (
                            PmrRecord $record,
                        ): bool => $record->included_in_computation &&
                            $record->status === 'RECOMMENDED',
                    )
                    ->map(
                        fn (
                            PmrRecord $r,
                        ) => (float) $r->recovery_rate_percentage,
                    )
                    ->filter(fn ($rate) => $rate > 0);
                $pmrRate = $validPmr->isNotEmpty()
                    ? (float) $validPmr->avg()
                    : null;
            }

            $firstRecord = $records->first() ?? $pile->pmrRecords->first();

            $groups->push([
                'pile' => $pile,
                'records' => $records->isNotEmpty() ? $latestRecords : collect(),
                'all_records' => $records,
                'conduct_number' => $latestConduct ?? 1,
                'calculation' => $calc,
                'mean' => $mean,
                'pmr_rate' => $pmrRate,
                'branch_name' => $pile->warehouse?->branch?->name ?? '—',
                'warehouse_name' => $pile->warehouse?->name ??
                    ($firstRecord?->warehouse_name ?? '—'),
                'pile_number' => $pile->pile_number ??
                    ($pile->number ?? ($firstRecord?->pile_number ?? '—')),
                'variety' => $pile->variety ?? ($firstRecord?->variety ?? '—'),
                'purity' => $pile->purity ?? $firstRecord?->purity,
                'mc' => $pile->mc ?? $firstRecord?->mc,
                'quality' => $pile->quality ?? ($firstRecord?->quality ?? ''),
                'aged_months' => $pile->aged_months ?? ($firstRecord?->aged_months ?? 0),
                'volume_kg' => $pile->volume_kg ?? ($firstRecord?->volume_kg ?? 0),
                'rice_millers' => $latestRiceMiller ?: '—',
            ]);
        }

        // 2. Fetch standalone AMR records without pile_id
        $standaloneRecords = $filters['gmr_filter'] === 'all' ? AmrRecord::query()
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
                fn (AmrRecord $record): string => implode('|', [
                    $record->warehouse_name,
                    $record->pile_number,
                    $record->variety,
                    $record->aged_months,
                    $record->volume_kg,
                    $record->rice_millers,
                ]),
            ) : collect();

        foreach ($standaloneRecords as $key => $standaloneGroup) {
            $first = $standaloneGroup->first();
            $calc = $this->calculationService->calculateForGroup(
                $standaloneGroup,
                $key,
            );
            $validRecoveries = $standaloneGroup
                ->map(fn ($r) => (float) $r->milling_recovery_percentage)
                ->filter(fn ($rate) => $rate > 0);
            $mean = $validRecoveries->isNotEmpty()
                ? $validRecoveries->avg()
                : null;

            $pmrRate = null;
            if ($first) {
                $matchingPmr = PmrCalculation::query()
                    ->whereHas('pile', function ($query) use ($first) {
                        $query
                            ->where('number', $first->pile_number)
                            ->whereHas(
                                'warehouse',
                                fn ($w) => $w->where(
                                    'name',
                                    $first->warehouse_name,
                                ),
                            );
                    })
                    ->latest('calculated_at')
                    ->first();

                if ($matchingPmr?->pmr_rate !== null) {
                    $pmrRate = (float) $matchingPmr->pmr_rate;
                } else {
                    $matchingRecords = PmrRecord::query()
                        ->where('warehouse_name', $first->warehouse_name)
                        ->where('pile_number', $first->pile_number)
                        ->get();

                    if ($matchingRecords->isNotEmpty()) {
                        $validRecoveriesPmr = $matchingRecords
                            ->map(
                                fn (
                                    PmrRecord $r,
                                ) => (float) $r->recovery_rate_percentage,
                            )
                            ->filter(fn ($rate) => $rate > 0);

                        $pmrRate = $validRecoveriesPmr->isNotEmpty()
                            ? (float) $validRecoveriesPmr->avg()
                            : null;
                    }
                }
            }

            $groups->push([
                'pile' => null,
                'records' => $standaloneGroup,
                'calculation' => $calc,
                'mean' => $mean,
                'pmr_rate' => $pmrRate,
                'branch_name' => '—',
                'warehouse_name' => $first?->warehouse_name ?? '—',
                'pile_number' => $first?->pile_number ?? '—',
                'variety' => $first?->variety ?? '—',
                'purity' => $first?->purity,
                'mc' => $first?->mc,
                'quality' => $first?->quality ?? '',
                'aged_months' => $first?->aged_months ?? 0,
                'volume_kg' => $first?->volume_kg ?? 0,
                'rice_millers' => $first?->rice_millers ?? '—',
            ]);
        }

        return $groups;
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
