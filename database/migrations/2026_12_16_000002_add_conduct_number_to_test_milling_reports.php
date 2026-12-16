<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('test_milling_reports', 'conduct_number')) {
            Schema::table('test_milling_reports', function (Blueprint $table): void {
                $table->unsignedInteger('conduct_number')->nullable()->after('form_type');
            });
        }

        foreach (DB::table('test_milling_reports')->get() as $report) {
            $recordsTable = $report->form_type === 'pmr' ? 'pmr_records' : 'amr_records';
            $conductNumber = DB::table($recordsTable)
                ->where('pile_id', $report->pile_id)
                ->max('conduct_number') ?? 1;

            DB::table('test_milling_reports')->where('id', $report->id)->update([
                'conduct_number' => $conductNumber,
            ]);

            $conductRecordIds = DB::table($recordsTable)
                ->where('pile_id', $report->pile_id)
                ->where('conduct_number', $conductNumber)
                ->pluck('id');

            DB::table('test_milling_report_trials')
                ->where('test_milling_report_id', $report->id)
                ->whereNotIn('record_id', $conductRecordIds)
                ->delete();
        }

        foreach (Schema::getIndexes('test_milling_reports') as $index) {
            if ($index['unique'] && $index['columns'] === ['pile_id', 'form_type']) {
                Schema::table('test_milling_reports', function (Blueprint $table) use ($index): void {
                    $table->dropUnique($index['name']);
                });
            }
        }

        if (! Schema::hasIndex('test_milling_reports', ['pile_id', 'form_type', 'conduct_number'], 'unique')) {
            Schema::table('test_milling_reports', function (Blueprint $table): void {
                $table->unique(['pile_id', 'form_type', 'conduct_number'], 'tm_reports_pile_type_conduct_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::table('test_milling_reports', function (Blueprint $table): void {
            $table->dropUnique('tm_reports_pile_type_conduct_unique');
            $table->dropColumn('conduct_number');
        });
    }
};
