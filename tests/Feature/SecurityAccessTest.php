<?php

namespace Tests\Feature;

use App\Models\AmrRecord;
use App\Models\Branch;
use App\Models\GmrApproval;
use App\Models\Milling;
use App\Models\Pile;
use App\Models\TestMillingReport;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\ReportValueBinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class SecurityAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_export_trial_reports_only(): void
    {
        $staff = User::factory()->create([
            'role' => 'STAFF',
            'branch_id' => Branch::create(['name' => 'Staff Branch'])->id,
        ]);
        $this->actingAs($staff);

        foreach (['amr', 'pmr'] as $type) {
            $this->get(route($type.'.export.excel'))->assertOk();
            $this->get(route($type.'.export.pdf'))->assertOk();
        }

        $this->get(route('gmr.summary'))->assertOk()->assertDontSee('Export GMR summary to Excel');
        $this->get(route('gmr.summary.export.excel'))->assertForbidden();
        $this->get(route('gmr.report.print'))->assertForbidden();
        $this->get(route('emr.export.excel'))->assertForbidden();
    }

    public function test_milling_and_approval_actions_enforce_branch_scope(): void
    {
        $branch = Branch::create(['name' => 'Local Branch']);
        $otherBranch = Branch::create(['name' => 'Other Branch']);
        $pile = $this->createPile($otherBranch);
        $milling = Milling::create(['branch_id' => $otherBranch->id, 'pile_id' => $pile->id]);
        $approval = GmrApproval::create(['branch_id' => $otherBranch->id, 'reference_number' => 'Other Branch Approval']);

        $this->actingAs(User::factory()->create(['role' => 'STAFF', 'branch_id' => $branch->id]));
        $this->get(route('millings.show', $milling))->assertForbidden();
        $this->post(route('millings.progress.store', $milling))->assertForbidden();
        $this->get(route('gmr-approvals.show', $approval))->assertForbidden();
        $this->assertDatabaseCount('milling_progress', 0);

        $this->actingAs(User::factory()->create(['role' => 'VIEWER', 'branch_id' => $branch->id]));
        $this->get(route('gmr-approvals.index'))->assertOk()->assertDontSee('Other Branch Approval');
        $this->get(route('gmr-approvals.show', $approval))->assertForbidden();
    }

    public function test_staff_can_complete_a_test_milling_report_and_viewer_can_only_read_it(): void
    {
        $branch = Branch::create(['name' => 'Local Branch']);
        $pile = $this->createPile($branch);
        $trials = [];
        foreach (range(1, 3) as $number) {
            $record = AmrRecord::factory()->create([
                'pile_id' => $pile->id,
                'conduct_number' => 1,
                'trial_number' => $number,
                'palay_input_kg' => 100,
                'rice_recovery_kg' => 60,
            ]);
            $trials[$record->id] = ['time_started' => '07:00', 'time_finished' => '08:00', 'by_products_kg' => 10, 'hull_kg' => 20];
        }
        $reportData = [
            'conduct_number' => 1,
            'report_date' => '2026-12-16',
            'region' => 'Region XII',
            'rice_mill' => 'Local Miller',
            'location' => 'Local Branch',
            'mill_type' => 'Commercial',
            'input_capacity_tons' => 1,
            'milling_degree' => 'Regular',
            'prepared_by' => 'Staff Member',
            'noted_by' => 'Supervisor',
            'trials' => $trials,
        ];

        $this->actingAs(User::factory()->create(['role' => 'STAFF', 'branch_id' => $branch->id]));
        $this->get(route('test-milling-reports.show', ['amr', $pile]))->assertOk()->assertSee('Save and Generate PDF');
        $response = $this->post(route('test-milling-reports.save', ['amr', $pile]), $reportData);
        $report = TestMillingReport::sole();
        $response->assertRedirect(route('test-milling-reports.pdf', $report));
        $this->get(route('test-milling-reports.pdf', $report))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs(User::factory()->create(['role' => 'VIEWER', 'branch_id' => $branch->id]));
        $this->get(route('test-milling-reports.show', ['amr', $pile]))
            ->assertOk()->assertSee('Local Miller')->assertDontSee('Save and Generate PDF');
        $this->post(route('test-milling-reports.save', ['amr', $pile]), $reportData)->assertForbidden();
        $this->get(route('test-milling-reports.pdf', $report))->assertForbidden();
    }

    public function test_disabled_sessions_and_pending_registrations_cannot_read_reports(): void
    {
        $viewer = User::factory()->create(['role' => 'VIEWER']);
        $this->actingAs($viewer)->get(route('amr.index'))->assertOk();
        $viewer->update(['is_active' => false]);
        $this->get(route('amr.index'))->assertRedirect(route('login'));

        $pending = User::factory()->create(['role' => 'STAFF', 'registration_expires_at' => now()->addHour()]);
        $this->actingAs($pending)->get(route('amr.index'))->assertRedirect(route('login'));
    }

    public function test_recovery_revokes_database_sessions_and_remember_tokens(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        DB::table('sessions')->insert([
            'id' => 'existing-session',
            'user_id' => $user->id,
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $this->post(route('password.update'), [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'existing-session']);
        $this->assertNull($user->fresh()->remember_token);
    }

    public function test_branchless_staff_cannot_read_reports_or_use_the_forced_password_change(): void
    {
        $user = User::factory()->create(['role' => 'STAFF', 'branch_id' => null, 'must_change_password' => false]);
        $this->actingAs($user)->get(route('amr.index'))->assertForbidden();
        $this->post(route('password.change.submit'), [
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertForbidden();
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_report_value_binder_preserves_formula_like_labels_as_text(): void
    {
        $sheet = (new Spreadsheet)->setValueBinder(new ReportValueBinder)->getActiveSheet();
        $sheet->setCellValue('A1', '=1+1');
        $sheet->setCellValue('A2', 2);

        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A1')->getDataType());
        $this->assertSame('=1+1', $sheet->getCell('A1')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('A2')->getDataType());
    }

    private function createPile(Branch $branch): Pile
    {
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'name' => 'Warehouse']);

        return Pile::create([
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'number' => 'P-01',
            'pile_number' => 'P-01',
            'variety' => 'Palay',
        ]);
    }
}
