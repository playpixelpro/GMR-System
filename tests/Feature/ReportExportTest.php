<?php

namespace Tests\Feature;

use App\Models\AmrRecord;
use App\Models\Branch;
use App\Models\Pile;
use App\Models\PmrRecord;
use App\Models\ReportColumnSetting;
use App\Models\User;
use App\Models\Warehouse;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'role' => 'RMEC',
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
            'is_active' => true,
        ]);
    }

    public function test_unauthenticated_users_are_redirected_to_login_for_exports(): void
    {
        $this->get(route('amr.export.excel'))->assertRedirect(route('login'));
        $this->get(route('amr.export.pdf'))->assertRedirect(route('login'));
        $this->get(route('pmr.export.excel'))->assertRedirect(route('login'));
        $this->get(route('pmr.export.pdf'))->assertRedirect(route('login'));
    }

    public function test_amr_report_view_renders_excel_and_pdf_buttons(): void
    {
        $response = $this->actingAs($this->user)->get(route('amr.index'));

        $response->assertOk();
        $response->assertSee(route('amr.export.excel'));
        $response->assertSee(route('amr.export.pdf'));
        $response->assertSee('Excel Export');
        $response->assertSee('PDF Download');
        $response->assertSee('Note: Volume values shown are before test milling.');
        $response->assertSee('Volume <br>(bags)', false);
    }

    public function test_pmr_report_view_renders_excel_and_pdf_buttons(): void
    {
        $response = $this->actingAs($this->user)->get(route('pmr.index'));

        $response->assertOk();
        $response->assertSee(route('pmr.export.excel'));
        $response->assertSee(route('pmr.export.pdf'));
        $response->assertSee('Excel Export');
        $response->assertSee('PDF Download');
        $response->assertSee('Note: Volume values shown are before test milling.');
        $response->assertSee('VOLUME <br> (bags)', false);
    }

    public function test_amr_export_excel_returns_valid_xlsx_stream(): void
    {
        $branch = Branch::create(['name' => 'Isabela Branch']);
        $warehouse = Warehouse::create(['name' => 'Santiago GID', 'branch_id' => $branch->id]);
        $pile = Pile::create([
            'number' => 'Pile 1',
            'warehouse_id' => $warehouse->id,
            'volume_kg' => 60000,
            'test_milling_volume_kg' => 10000,
        ]);

        AmrRecord::create([
            'pile_id' => $pile->id,
            'warehouse_name' => $warehouse->name,
            'pile_number' => $pile->number,
            'trial_number' => 1,
            'palay_input_kg' => 1000,
            'rice_recovery_kg' => 650,
            'rice_millers' => 'Golden Rice Mill',
            'status' => 'RECOMMENDED',
            'included_in_computation' => true,
        ]);

        $response = $this->actingAs($this->user)->get(route('amr.export.excel'));

        $response->assertOk();
        $this->assertStringContainsString('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('AMR_Report_', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));

        $tempFile = tempnam(sys_get_temp_dir(), 'amr_xlsx_');
        file_put_contents($tempFile, $response->streamedContent());
        $spreadsheet = IOFactory::load($tempFile);
        $sheet = $spreadsheet->getActiveSheet();
        $this->assertSame('Volume Before Test Milling (50kg bags)', $sheet->getCell('J5')->getValue());
        $this->assertSame('Volume After Test Milling (50kg bags)', $sheet->getCell('K5')->getValue());
        $this->assertSame('Rec Rate (%)', $sheet->getCell('P5')->getValue());
        $this->assertSame('Mean (%)', $sheet->getCell('Q5')->getValue());
        $this->assertSame('AMR (%)', $sheet->getCell('R5')->getValue());
        $this->assertEquals(1200, $sheet->getCell('J6')->getValue());
        $this->assertEquals(1000, $sheet->getCell('K6')->getValue());
        $this->assertEquals(65, $sheet->getCell('P6')->getValue());
        $this->assertStringNotContainsString('%', (string) $sheet->getCell('P6')->getValue());
        $this->assertEquals(65, $sheet->getCell('Q6')->getValue());
        $this->assertStringNotContainsString('%', (string) $sheet->getCell('Q6')->getValue());
        $this->assertEquals(65, $sheet->getCell('R6')->getValue());
        $this->assertStringNotContainsString('%', (string) $sheet->getCell('R6')->getValue());
        unlink($tempFile);
    }

    public function test_amr_export_pdf_returns_pdf_file(): void
    {
        $branch = Branch::create(['name' => 'Isabela Branch']);
        $warehouse = Warehouse::create(['name' => 'Santiago GID', 'branch_id' => $branch->id]);
        $pile = Pile::create(['number' => 'Pile 1', 'warehouse_id' => $warehouse->id, 'volume_kg' => 60000]);

        AmrRecord::create([
            'pile_id' => $pile->id,
            'warehouse_name' => $warehouse->name,
            'pile_number' => $pile->number,
            'trial_number' => 1,
            'palay_input_kg' => 1000,
            'rice_recovery_kg' => 650,
            'rice_millers' => 'Golden Rice Mill',
            'status' => 'RECOMMENDED',
            'included_in_computation' => true,
        ]);

        $response = $this->actingAs($this->user)->get(route('amr.export.pdf'));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('AMR_Report_', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('.pdf', (string) $response->headers->get('content-disposition'));
    }

    public function test_pmr_export_excel_returns_valid_xlsx_stream(): void
    {
        $branch = Branch::create(['name' => 'Isabela Branch']);
        $warehouse = Warehouse::create(['name' => 'Santiago GID', 'branch_id' => $branch->id]);
        $pile = Pile::create([
            'number' => 'Pile 2',
            'warehouse_id' => $warehouse->id,
            'volume_kg' => 45000,
            'test_milling_volume_kg' => 5000,
        ]);

        PmrRecord::create([
            'pile_id' => $pile->id,
            'warehouse_name' => $warehouse->name,
            'pile_number' => $pile->number,
            'trial_number' => 1,
            'milling_recovery' => 65.5,
            'status' => 'RECOMMENDED',
            'included_in_computation' => true,
        ]);

        $response = $this->actingAs($this->user)->get(route('pmr.export.excel'));

        $response->assertOk();
        $this->assertStringContainsString('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('PMR_Report_', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));

        $tempFile = tempnam(sys_get_temp_dir(), 'pmr_xlsx_');
        file_put_contents($tempFile, $response->streamedContent());
        $spreadsheet = IOFactory::load($tempFile);
        $sheet = $spreadsheet->getActiveSheet();
        $this->assertSame('Volume Before Test Milling (50kg bags)', $sheet->getCell('J5')->getValue());
        $this->assertSame('Volume After Test Milling (50kg bags)', $sheet->getCell('K5')->getValue());
        $this->assertSame('Recovery Rate (%)', $sheet->getCell('M5')->getValue());
        $this->assertSame('Mean (%)', $sheet->getCell('N5')->getValue());
        $this->assertSame('PMR (%)', $sheet->getCell('O5')->getValue());
        $this->assertEquals(900, $sheet->getCell('J6')->getValue());
        $this->assertEquals(800, $sheet->getCell('K6')->getValue());
        $this->assertEquals(65.5, $sheet->getCell('M6')->getValue());
        $this->assertStringNotContainsString('%', (string) $sheet->getCell('M6')->getValue());
        $this->assertEquals(65.5, $sheet->getCell('N6')->getValue());
        $this->assertStringNotContainsString('%', (string) $sheet->getCell('N6')->getValue());
        $this->assertEquals(65.5, $sheet->getCell('O6')->getValue());
        $this->assertStringNotContainsString('%', (string) $sheet->getCell('O6')->getValue());
        unlink($tempFile);
    }

    public function test_emr_export_excel_includes_volumes_before_and_after_test_milling(): void
    {
        $branch = Branch::create(['name' => 'EMR Export Branch']);
        $warehouse = Warehouse::create([
            'name' => 'EMR Export Warehouse',
            'branch_id' => $branch->id,
        ]);
        Pile::create([
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'number' => 'EMR-1',
            'pile_number' => 'EMR-1',
            'variety' => 'PD',
            'volume_kg' => 60000,
            'test_milling_volume_kg' => 10000,
        ]);
        $rmec = User::factory()->create([
            'role' => 'RMEC',
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $response = $this->actingAs($rmec)->get(route('emr.export.excel'));
        $response->assertOk();

        $tempFile = tempnam(sys_get_temp_dir(), 'emr_xlsx_');
        file_put_contents($tempFile, $response->streamedContent());
        $spreadsheet = IOFactory::load($tempFile);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertSame('Volume Before Test Milling (net kg)', $sheet->getCell('G5')->getValue());
        $this->assertSame('Volume Before Test Milling (50kg bags)', $sheet->getCell('H5')->getValue());
        $this->assertSame('Volume After Test Milling (50kg bags)', $sheet->getCell('I5')->getValue());
        $this->assertSame(60000.0, (float) $sheet->getCell('G6')->getValue());
        $this->assertSame(1200.0, (float) $sheet->getCell('H6')->getValue());
        $this->assertSame(1000.0, (float) $sheet->getCell('I6')->getValue());

        unlink($tempFile);
    }

    public function test_pmr_export_pdf_returns_pdf_file(): void
    {
        $branch = Branch::create(['name' => 'Isabela Branch']);
        $warehouse = Warehouse::create(['name' => 'Santiago GID', 'branch_id' => $branch->id]);
        $pile = Pile::create(['number' => 'Pile 2', 'warehouse_id' => $warehouse->id, 'volume_kg' => 45000]);

        PmrRecord::create([
            'pile_id' => $pile->id,
            'warehouse_name' => $warehouse->name,
            'pile_number' => $pile->number,
            'trial_number' => 1,
            'milling_recovery' => 65.5,
            'status' => 'RECOMMENDED',
            'included_in_computation' => true,
        ]);

        $response = $this->actingAs($this->user)->get(route('pmr.export.pdf'));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('PMR_Report_', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('.pdf', (string) $response->headers->get('content-disposition'));
    }

    public function test_pdf_views_do_not_contain_percent_symbol_in_rate_cells(): void
    {
        $branch = Branch::create(['name' => 'Isabela Branch']);
        $warehouse = Warehouse::create(['name' => 'Santiago GID', 'branch_id' => $branch->id]);
        $pile = Pile::create(['number' => 'Pile 1', 'warehouse_id' => $warehouse->id, 'volume_kg' => 60000]);

        $amr = AmrRecord::create([
            'pile_id' => $pile->id,
            'warehouse_name' => $warehouse->name,
            'pile_number' => $pile->number,
            'trial_number' => 1,
            'palay_input_kg' => 1000,
            'rice_recovery_kg' => 650,
            'rice_millers' => 'Golden Rice Mill',
            'status' => 'RECOMMENDED',
            'included_in_computation' => true,
        ]);

        $pmr = PmrRecord::create([
            'pile_id' => $pile->id,
            'warehouse_name' => $warehouse->name,
            'pile_number' => $pile->number,
            'trial_number' => 1,
            'milling_recovery' => 65.5,
            'status' => 'RECOMMENDED',
            'included_in_computation' => true,
        ]);

        $amrGroups = collect([
            [
                'records' => collect([$amr]),
                'pile' => $pile,
                'warehouse_name' => $warehouse->name,
                'branch_name' => $branch->name,
                'pile_number' => $pile->number,
                'variety' => 'V1',
                'purity' => 95,
                'mc' => 14,
                'quality' => 'good',
                'aged_months' => 2,
                'volume_kg' => 60000,
                'rice_millers' => 'Golden Rice Mill',
            ],
        ]);

        $amrHtml = view('reports.pdf.amr', [
            'recordGroups' => $amrGroups,
            'filterBranch' => null,
            'filterWarehouse' => null,
            'generatedAt' => 'October 02, 2026 12:00 PM',
        ])->render();

        $this->assertStringContainsString('Rec Rate (%)', $amrHtml);
        $this->assertStringContainsString('Mean (%)', $amrHtml);
        $this->assertStringContainsString('AMR (%)', $amrHtml);
        $this->assertStringContainsString('65.00', $amrHtml);
        $this->assertStringNotContainsString('65.00%', $amrHtml);

        $pmrGroups = collect([
            [
                'records' => collect([$pmr]),
                'pile' => $pile,
                'warehouse_name' => $warehouse->name,
                'branch_name' => $branch->name,
                'pile_number' => $pile->number,
                'variety' => 'V1',
                'purity' => 95,
                'mc' => 14,
                'quality' => 'good',
                'aged_months' => 2,
                'volume_kg' => 60000,
            ],
        ]);

        $pmrHtml = view('reports.pdf.pmr', [
            'recordGroups' => $pmrGroups,
            'filterBranch' => null,
            'filterWarehouse' => null,
            'generatedAt' => 'October 02, 2026 12:00 PM',
        ])->render();

        $this->assertStringContainsString('Recovery Rate (%)', $pmrHtml);
        $this->assertStringContainsString('Mean (%)', $pmrHtml);
        $this->assertStringContainsString('PMR (%)', $pmrHtml);
        $this->assertStringContainsString('65.50', $pmrHtml);
        $this->assertStringNotContainsString('65.50%', $pmrHtml);
    }

    #[TestWith(['amr', AmrRecord::class, 'S', 'T'])]
    #[TestWith(['pmr', PmrRecord::class, 'P', 'Q'])]
    public function test_pending_exports_show_status_and_remarks_for_each_pile(string $report, string $recordClass, string $statusColumn, string $remarksColumn): void
    {
        config(['nfa.active_profile' => 'standard', 'nfa.profiles.standard.pmr.max_cv_percent' => 1.0]);
        $branch = Branch::create(['name' => 'Pending Branch']);
        $warehouse = Warehouse::create(['name' => 'Pending Warehouse', 'branch_id' => $branch->id]);
        $pile = Pile::create([
            'number' => 'TRIAL-IN-PROGRESS',
            'warehouse_id' => $warehouse->id,
            'volume_kg' => 60000,
            'amr_status' => 'pending',
            'pmr_status' => 'pending',
        ]);
        foreach ([1 => 580, 2 => 590, 3 => 850] as $trial => $riceRecovery) {
            $recordClass::factory()->create([
                'pile_id' => $pile->id,
                'warehouse_name' => $warehouse->name,
                'pile_number' => $pile->number,
                'trial_number' => $trial,
                'palay_input_kg' => 1000,
                'rice_recovery_kg' => $riceRecovery,
                'status' => 'PENDING',
            ]);
        }
        Pile::create([
            'number' => 'WAITING-FOR-TRIALS',
            'warehouse_id' => $warehouse->id,
            'variety' => 'PD',
            'volume_kg' => 60000,
        ]);
        $query = ['warehouse_id' => $warehouse->id, 'gmr_filter' => 'pending'];
        $this->actingAs($this->user);

        $excel = $this->get(route($report.'.export.excel', $query))->assertOk();
        $tempFile = tempnam(sys_get_temp_dir(), 'pending_export_');
        try {
            file_put_contents($tempFile, $excel->streamedContent());
            $sheet = IOFactory::load($tempFile)->getActiveSheet();
            $this->assertStringContainsString('GMR Status: Pending', (string) $sheet->getCell('A3')->getValue());
            $this->assertSame('Pending', $sheet->getCell($statusColumn.'6')->getValue());
            $this->assertSame('Remarks', $sheet->getCell($remarksColumn.'5')->getValue());
            $this->assertSame($remarksColumn, $sheet->getHighestColumn());
            $this->assertContains($remarksColumn.'6:'.$remarksColumn.'8', $sheet->getMergeCells());
            $this->assertStringContainsString('Outlier excluded (trial 3).', (string) $sheet->getCell($remarksColumn.'6')->getValue());
            $this->assertStringContainsString(strtoupper($report).' (58.50%) is 60.0% or below.', (string) $sheet->getCell($remarksColumn.'6')->getValue());
            $this->assertStringContainsString('0/3', (string) $sheet->getCell($remarksColumn.'9')->getValue());
            if ($report === 'pmr') {
                $this->assertStringContainsString('CV of 1.21% exceeds the 1% limit.', (string) $sheet->getCell($remarksColumn.'6')->getValue());
            }
        } finally {
            unlink($tempFile);
        }

        $pdf = app('dompdf.wrapper');
        $remarksRightEdge = null;
        $pdf->getDomPDF()->setCallbacks([
            [
                'event' => 'end_frame',
                'f' => static function ($frame) use (&$remarksRightEdge): void {
                    $node = $frame->get_node();
                    if ($node->nodeName === 'th' && strcasecmp(trim($node->textContent), 'Remarks') === 0) {
                        [$left, , $width] = $frame->get_border_box();
                        $remarksRightEdge = $left + $width;
                    }
                },
            ],
        ]);
        Pdf::shouldReceive('loadView')->once()->andReturnUsing(function (string $template, array $data) use ($pdf, $report) {
            $html = view($template, $data)->render();
            $this->assertStringContainsString('GMR Status: <strong>Pending</strong>', $html);
            $this->assertStringContainsString('<span class="badge badge-neutral">Pending</span>', $html);
            $this->assertStringContainsString('>Remarks</th>', $html);
            $this->assertStringContainsString('Outlier excluded (trial 3).', $html);
            $this->assertStringContainsString(strtoupper($report).' (58.50%) is 60.0% or below.', $html);
            $this->assertStringContainsString('0/3', $html);
            if ($report === 'pmr') {
                $this->assertStringContainsString('CV of 1.21% exceeds the 1% limit.', $html);
            }

            return $pdf->loadHTML($html);
        });

        $this->get(route($report.'.export.pdf', $query))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertNotNull($remarksRightEdge);
        $this->assertLessThan($pdf->getDomPDF()->getCanvas()->get_width(), $remarksRightEdge);
    }

    #[TestWith(['amr', 'Pile No.', 'Rec Rate (%)'])]
    #[TestWith(['pmr', 'Pile Number', 'Recovery Rate (%)'])]
    public function test_exports_omit_hidden_columns_and_keep_pending_remarks(string $report, string $pileHeader, string $recoveryHeader): void
    {
        $branch = Branch::create(['name' => 'Column Settings Branch']);
        $warehouse = Warehouse::create(['name' => 'Column Settings Warehouse', 'branch_id' => $branch->id]);
        Pile::create([
            'number' => 'VISIBLE-PILE',
            'warehouse_id' => $warehouse->id,
            'variety' => 'Hidden Variety',
            'volume_kg' => 60000,
        ]);
        ReportColumnSetting::setForReport($report, ['variety']);
        $query = [
            'gmr_filter' => 'pending',
            'visible_columns' => 'status,pile_number,recovery_rate,actions,invalid_key',
        ];
        $this->actingAs($this->user);

        $excel = $this->get(route($report.'.export.excel', $query))->assertOk();
        $tempFile = tempnam(sys_get_temp_dir(), 'visible_export_');
        try {
            file_put_contents($tempFile, $excel->streamedContent());
            $sheet = IOFactory::load($tempFile)->getActiveSheet();
            $this->assertSame('D', $sheet->getHighestColumn());
            $this->assertSame([$pileHeader, $recoveryHeader, 'Status', 'Remarks'], $sheet->rangeToArray('A5:D5')[0]);
            $this->assertSame('VISIBLE-PILE', $sheet->getCell('A6')->getValue());
            $this->assertSame('Pending', $sheet->getCell('C6')->getValue());
            $this->assertStringContainsString('0/3', (string) $sheet->getCell('D6')->getValue());
            $this->assertContains('A6:A8', $sheet->getMergeCells());
        } finally {
            unlink($tempFile);
        }

        $pdf = app('dompdf.wrapper');
        Pdf::shouldReceive('loadView')->once()->andReturnUsing(function (string $template, array $data) use ($pdf) {
            $html = view($template, $data)->render();
            $this->assertMatchesRegularExpression('/<thead>\s*<tr>\s*<th[^>]*>Pile No\.<\/th>\s*<th[^>]*>(?:Rec|Recovery) Rate \(%\)<\/th>\s*<th[^>]*>Status<\/th>\s*<th[^>]*>Remarks<\/th>\s*<\/tr>\s*<\/thead>/', $html);
            $this->assertStringContainsString('VISIBLE-PILE', $html);
            $this->assertStringNotContainsString('Hidden Variety', $html);
            $this->assertStringContainsString('0/3', $html);

            return $pdf->loadHTML($html);
        });

        $this->get(route($report.'.export.pdf', $query))->assertOk();

        $defaultExcel = $this->get(route($report.'.export.excel'))->assertOk();
        $tempFile = tempnam(sys_get_temp_dir(), 'default_export_');
        try {
            file_put_contents($tempFile, $defaultExcel->streamedContent());
            $sheet = IOFactory::load($tempFile)->getActiveSheet();
            $this->assertSame('A', $sheet->getHighestColumn());
            $this->assertSame('Variety', $sheet->getCell('A5')->getValue());
            $this->assertSame('Hidden Variety', $sheet->getCell('A6')->getValue());
        } finally {
            unlink($tempFile);
        }
    }

    public function test_exports_with_branch_warehouse_and_gmr_status_filters(): void
    {
        $branch = Branch::create(['name' => 'Isabela Branch']);
        $warehouse = Warehouse::create(['name' => 'Santiago GID', 'branch_id' => $branch->id]);

        $query = [
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'gmr_filter' => 'approved',
        ];

        $amrExcel = $this->actingAs($this->user)->get(route('amr.export.excel', $query));
        $amrExcel->assertOk();
        $amrTempFile = tempnam(sys_get_temp_dir(), 'amr_gmr_filter_');
        file_put_contents($amrTempFile, $amrExcel->streamedContent());
        $amrSpreadsheet = IOFactory::load($amrTempFile);
        $this->assertStringContainsString('GMR Status: Approved by CO', (string) $amrSpreadsheet->getActiveSheet()->getCell('A3')->getValue());
        $this->assertSame('S', $amrSpreadsheet->getActiveSheet()->getHighestColumn());
        unlink($amrTempFile);

        $this->actingAs($this->user)->get(route('amr.export.pdf', $query))->assertOk();

        $pmrExcel = $this->actingAs($this->user)->get(route('pmr.export.excel', $query));
        $pmrExcel->assertOk();
        $pmrTempFile = tempnam(sys_get_temp_dir(), 'pmr_gmr_filter_');
        file_put_contents($pmrTempFile, $pmrExcel->streamedContent());
        $pmrSpreadsheet = IOFactory::load($pmrTempFile);
        $this->assertStringContainsString('GMR Status: Approved by CO', (string) $pmrSpreadsheet->getActiveSheet()->getCell('A3')->getValue());
        $this->assertSame('P', $pmrSpreadsheet->getActiveSheet()->getHighestColumn());
        unlink($pmrTempFile);

        $this->actingAs($this->user)->get(route('pmr.export.pdf', $query))->assertOk();
    }
}
