<?php

namespace App\Http\Controllers;

use App\Models\AmrRecord;
use App\Models\Branch;
use App\Models\Miller;
use App\Models\Pile;
use App\Models\PmrRecord;
use App\Models\TestMillingReport;
use App\Models\Warehouse;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class TestMillingReportController extends Controller
{
    private const MINIMUM_REPORT_VOLUME_KG = 50000;

    private const MINIMUM_REPORT_VOLUME_MESSAGE = 'Piles with less than 1,000 bags (50,000 kg) are exempt from commercial test milling and do not have a Test Milling Report.';

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $formType = $filters['form_type'];
        $recordRelation = $formType === 'pmr' ? 'pmrRecords' : 'amrRecords';
        $user = $request->user();
        $branchRestricted = (bool) $user?->isBranchRestricted();

        $piles = Pile::query()
            ->with([
                'warehouse.branch',
                'testMillingReports' => fn ($query) => $query->where('form_type', $formType),
                $recordRelation => fn ($query) => $query->orderBy('conduct_number')->orderBy('trial_number'),
            ])
            ->whereHas($recordRelation)
            ->where(function ($query): void {
                $query->whereNull('volume_kg')
                    ->orWhere('volume_kg', '>=', self::MINIMUM_REPORT_VOLUME_KG);
            })
            ->when($branchRestricted, function ($query) use ($user): void {
                $query->whereHas('warehouse', fn ($warehouseQuery) => $warehouseQuery->where('branch_id', $user->branch_id));
            })
            ->when($filters['branch_id'], function ($query, $branchId): void {
                $query->where(function ($branchQuery) use ($branchId): void {
                    $branchQuery->where('branch_id', $branchId)
                        ->orWhereHas('warehouse', fn ($warehouseQuery) => $warehouseQuery->where('branch_id', $branchId));
                });
            })
            ->when($filters['warehouse_id'], fn ($query, $warehouseId) => $query->where('warehouse_id', $warehouseId))
            ->when($filters['gmr_filter'] !== 'all', function ($query) use ($filters): void {
                match ($filters['gmr_filter']) {
                    'submitted' => $query->where('gmr_status', 'submitted'),
                    'approved' => $query->where('gmr_status', 'approved'),
                    default => $query->whereNull('gmr_status'),
                };
            })
            ->orderBy('warehouse_id')
            ->orderBy('pile_number')
            ->get();

        return view('reports.test-milling.index', [
            'piles' => $piles,
            'filters' => $filters,
            'branches' => Branch::query()
                ->when($branchRestricted, fn ($query) => $query->whereKey($user->branch_id))
                ->orderBy('name')->get(['id', 'name']),
            'warehouses' => Warehouse::query()
                ->when($filters['branch_id'], fn ($query, $branchId) => $query->where('branch_id', $branchId))
                ->when($branchRestricted, fn ($query) => $query->where('branch_id', $user->branch_id))
                ->orderBy('name')->get(['id', 'branch_id', 'name']),
        ]);
    }

    public function show(Request $request, string $formType, Pile $pile): View|RedirectResponse
    {
        $formType = $this->validatedFormType($formType);
        $this->authorizePile($request, $pile);
        if ($this->isBelowMinimumReportVolume($pile)) {
            return redirect()->route('test-milling-reports.index', ['form_type' => $formType])
                ->with('status', self::MINIMUM_REPORT_VOLUME_MESSAGE);
        }

        $allRecords = $this->recordsFor($formType, $pile);
        abort_if($allRecords->isEmpty(), 404);
        $conductNumbers = $allRecords->pluck('conduct_number')->filter()->unique()->sort()->values();
        if ($conductNumbers->isEmpty()) {
            $conductNumbers = collect([1]);
        }
        $latestConduct = (int) $conductNumbers->max();
        $conductNumber = $request->integer('conduct_number');
        if (! $conductNumbers->contains($conductNumber)) {
            $conductNumber = $latestConduct;
        }
        $records = $this->recordsFor($formType, $pile, $conductNumber);
        if ($records->count() !== 3) {
            return view('reports.test-milling.unavailable', [
                'formType' => $formType,
                'pile' => $pile,
                'message' => 'A Test Milling Report requires exactly three trials in the selected conduct. This conduct currently has '.$records->count().'. Add or correct the missing trials in the AMR/PMR report first.',
            ]);
        }
        $conductOptions = $conductNumbers->mapWithKeys(function ($number) use ($formType, $pile): array {
            $conductRecords = $this->recordsFor($formType, $pile, (int) $number);
            $date = $conductRecords->pluck('test_milling_date')->filter()->max();
            $dateLabel = $date ? $date->format('M d, Y') : 'Date not recorded';

            return [$number => "Conduct {$number} · {$dateLabel} · {$conductRecords->count()} trial(s)"];
        });

        $report = TestMillingReport::query()->firstOrNew([
            'pile_id' => $pile->id,
            'form_type' => $formType,
            'conduct_number' => $conductNumber,
        ]);
        $report->loadMissing('trials');

        if (! $report->exists) {
            $report->report_date = $records->pluck('test_milling_date')->filter()->max();
            $report->rice_mill = $records->pluck('rice_millers')->filter()->first();
        }

        $millerName = trim((string) $report->rice_mill);
        $millerAddress = $millerName === ''
            ? null
            : Miller::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($millerName)])->value('address');

        if (! $report->exists || ($millerAddress && $report->location === $pile->warehouse?->name)) {
            $report->location = $millerAddress;
        }

        $isReadOnly = $pile->isArchived() || $pile->isGmrVoided();

        return view('reports.test-milling.form', compact('formType', 'pile', 'records', 'report', 'conductNumbers', 'conductNumber', 'conductOptions', 'isReadOnly'));
    }

    public function save(Request $request, string $formType, Pile $pile): Response
    {
        $formType = $this->validatedFormType($formType);
        $this->authorizePile($request, $pile);
        abort_if($pile->isArchived() || $pile->isGmrVoided(), 403, 'A completed or invalidated pile cycle is read-only.');
        if ($this->isBelowMinimumReportVolume($pile)) {
            return redirect()->route('test-milling-reports.index', ['form_type' => $formType])
                ->with('status', self::MINIMUM_REPORT_VOLUME_MESSAGE);
        }

        $conductNumber = $request->integer('conduct_number');
        abort_if($conductNumber < 1, 404);
        $allConductNumbers = $this->conductNumbersFor($formType, $pile);
        abort_unless($allConductNumbers->contains($conductNumber), 404);
        $records = $this->recordsFor($formType, $pile, $conductNumber);
        abort_if($records->isEmpty(), 404);
        if ($records->count() !== 3) {
            return back()->with('status', 'A Test Milling Report requires exactly three trials in the selected conduct. Add or correct the missing trials in the AMR/PMR report first.');
        }

        if ($records->contains(fn ($record) => blank($record->variety ?? $record->pile?->variety)
            || $record->palay_input_kg === null
            || $record->rice_recovery_kg === null)) {
            return back()->withErrors([
                'trials' => 'A variety, palay input, or rice output value is missing from the source trial. Update it in the AMR/PMR report before generating this report.',
            ])->withInput();
        }

        $rules = [
            'report_date' => ['required', 'date'],
            'region' => ['required', 'string', 'max:100'],
            'rice_mill' => ['required', 'string', 'max:191'],
            'location' => ['required', 'string', 'max:191'],
            'mill_type' => ['required', 'string', 'max:100'],
            'input_capacity_tons' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'milling_degree' => ['required', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'prepared_by' => ['required', 'string', 'max:191'],
            'noted_by' => ['required', 'string', 'max:191'],
            'trials' => ['required', 'array'],
            'trials.*.time_started' => ['required', 'date_format:H:i'],
            'trials.*.time_finished' => ['required', 'date_format:H:i'],
            'trials.*.by_products_kg' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'trials.*.hull_kg' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ];

        $validated = $request->validate($rules);
        $validRecordIds = $records->modelKeys();
        $submittedRecordIds = collect(array_keys($validated['trials']))->map(fn ($id) => (int) $id);
        if ($submittedRecordIds->sort()->values()->all() !== collect($validRecordIds)->sort()->values()->all()) {
            return back()->withErrors(['trials' => 'The trial list changed. Reload this page and try again.'])->withInput();
        }

        $report = DB::transaction(function () use ($pile, $formType, $conductNumber, $validated, $records): TestMillingReport {
            $report = TestMillingReport::query()->updateOrCreate(
                ['pile_id' => $pile->id, 'form_type' => $formType, 'conduct_number' => $conductNumber],
                collect($validated)->except('trials')->all(),
            );

            $recordIds = $records->modelKeys();
            $report->trials()->whereNotIn('record_id', $recordIds)->delete();

            foreach ($records as $record) {
                $report->trials()->updateOrCreate(
                    ['record_id' => $record->id],
                    $validated['trials'][$record->id],
                );
            }

            return $report;
        });

        return redirect()->route('test-milling-reports.pdf', $report);
    }

    public function pdf(Request $request, TestMillingReport $report): Response
    {
        $this->authorizePile($request, $report->pile);
        $formType = $this->validatedFormType($report->form_type);
        if ($this->isBelowMinimumReportVolume($report->pile)) {
            return redirect()->route('test-milling-reports.index', ['form_type' => $formType])
                ->with('status', self::MINIMUM_REPORT_VOLUME_MESSAGE);
        }

        $records = $this->recordsFor($formType, $report->pile, (int) $report->conduct_number);
        if ($records->count() !== 3) {
            return redirect()->route('test-milling-reports.show', [
                'formType' => $formType,
                'pile' => $report->pile,
                'conduct_number' => $report->conduct_number,
            ])->with('status', 'A Test Milling Report requires exactly three trials in the selected conduct. Add or correct the missing trials in the AMR/PMR report first.');
        }
        $trialDetails = $report->trials->keyBy('record_id');
        abort_if(
            blank($report->report_date) || blank($report->region) || blank($report->rice_mill) || blank($report->location)
                || blank($report->mill_type) || blank($report->input_capacity_tons)
                || blank($report->milling_degree) || blank($report->prepared_by) || blank($report->noted_by)
                || $records->isEmpty() || $report->trials->count() !== $records->count()
                || $records->contains(fn ($record) => blank($record->variety ?? $record->pile?->variety)
                    || $record->palay_input_kg === null
                    || $record->rice_recovery_kg === null
                    || blank($trialDetails->get($record->id)?->time_started)
                    || blank($trialDetails->get($record->id)?->time_finished)
                    || $trialDetails->get($record->id)?->by_products_kg === null
                    || $trialDetails->get($record->id)?->hull_kg === null),
            422,
            'Complete all missing report and trial details before generating the report.',
        );
        $rows = $records->map(function ($record) use ($trialDetails) {
            $details = $trialDetails->get($record->id);
            $input = (float) ($record->palay_input_kg ?? 0);
            $rice = (float) ($record->rice_recovery_kg ?? 0);
            $byProducts = (float) ($details?->by_products_kg ?? 0);
            $hull = (float) ($details?->hull_kg ?? 0);
            $total = $rice + $byProducts + $hull;

            return [
                'trial' => $record->trial_number,
                'time_started' => $details?->time_started,
                'time_finished' => $details?->time_finished,
                'variety' => $record->variety ?? $record->pile?->variety,
                'input' => $input,
                'rice' => $rice,
                'by_products' => $byProducts,
                'hull' => $hull,
                'total' => $total,
                'losses' => $input - $total,
            ];
        });

        $totals = collect(['input', 'rice', 'by_products', 'hull', 'total', 'losses'])
            ->mapWithKeys(fn ($key) => [$key => $rows->sum($key)]);
        $averages = $totals->map(fn ($value) => $value / max(1, $rows->count()));

        $pdf = Pdf::loadView('reports.test-milling.pdf', [
            'report' => $report,
            'pile' => $report->pile->loadMissing('warehouse.branch'),
            'rows' => $rows,
            'totals' => $totals,
            'averages' => $averages,
        ])->setPaper('a4', 'landscape');

        return $pdf->stream('Annex-7-Test-Milling-Report-'.$report->id.'.pdf');
    }

    private function filters(Request $request): array
    {
        $user = $request->user();
        $branchId = $user?->isBranchRestricted()
            ? (int) $user->branch_id
            : ($request->integer('branch_id') ?: null);

        return [
            'form_type' => in_array($request->input('form_type'), ['amr', 'pmr'], true) ? $request->input('form_type') : 'amr',
            'branch_id' => $branchId,
            'warehouse_id' => $request->integer('warehouse_id') ?: null,
            'gmr_filter' => in_array($request->input('gmr_filter'), ['ongoing', 'submitted', 'approved', 'all'], true)
                ? $request->input('gmr_filter')
                : 'ongoing',
        ];
    }

    private function validatedFormType(string $formType): string
    {
        abort_unless(in_array($formType, ['amr', 'pmr'], true), 404);

        return $formType;
    }

    private function isBelowMinimumReportVolume(Pile $pile): bool
    {
        return $pile->volume_kg !== null
            && (float) $pile->volume_kg < self::MINIMUM_REPORT_VOLUME_KG;
    }

    private function conductNumbersFor(string $formType, Pile $pile)
    {
        $conductNumbers = $this->recordsFor($formType, $pile)
            ->pluck('conduct_number')->filter()->unique()->sort()->values();

        return $conductNumbers->isEmpty() ? collect([1]) : $conductNumbers;
    }

    private function recordsFor(string $formType, Pile $pile, ?int $conductNumber = null)
    {
        $model = $formType === 'amr' ? AmrRecord::class : PmrRecord::class;

        return $model::query()->where('pile_id', $pile->id)
            ->when($conductNumber !== null, function ($query) use ($conductNumber): void {
                $query->where(function ($conductQuery) use ($conductNumber): void {
                    $conductQuery->where('conduct_number', $conductNumber);
                    if ($conductNumber === 1) {
                        $conductQuery->orWhereNull('conduct_number');
                    }
                });
            })
            ->with('pile.warehouse.branch')
            ->orderBy('conduct_number')
            ->orderBy('trial_number')
            ->get();
    }

    private function authorizePile(Request $request, Pile $pile): void
    {
        $user = $request->user();
        abort_unless($user->canAccessBranch($pile->warehouse?->branch_id), 403);
    }
}
