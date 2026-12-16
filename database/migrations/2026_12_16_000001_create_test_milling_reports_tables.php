<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('test_milling_reports')) {
            Schema::create('test_milling_reports', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pile_id')->constrained()->cascadeOnDelete();
                $table->string('form_type', 3);
                $table->unsignedInteger('conduct_number')->nullable();
                $table->date('report_date')->nullable();
                $table->string('region')->nullable();
                $table->string('rice_mill')->nullable();
                $table->string('location')->nullable();
                $table->string('mill_type')->nullable();
                $table->decimal('input_capacity_tons', 10, 3)->nullable();
                $table->string('milling_degree')->nullable();
                $table->text('remarks')->nullable();
                $table->string('prepared_by')->nullable();
                $table->string('noted_by')->nullable();
                $table->timestamps();

                $table->unique(['pile_id', 'form_type', 'conduct_number'], 'tm_reports_pile_type_conduct_unique');
            });
        }

        if (! Schema::hasTable('test_milling_report_trials')) {
            Schema::create('test_milling_report_trials', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('test_milling_report_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('record_id');
                $table->string('variety')->nullable();
                $table->decimal('palay_input_kg', 12, 3)->nullable();
                $table->decimal('rice_kg', 12, 3)->nullable();
                $table->time('time_started')->nullable();
                $table->time('time_finished')->nullable();
                $table->decimal('by_products_kg', 12, 3)->nullable();
                $table->decimal('hull_kg', 12, 3)->nullable();
                $table->timestamps();

                $table->unique(['test_milling_report_id', 'record_id'], 'tm_trials_report_record_unique');
            });
        }

        if (! Schema::hasColumn('test_milling_reports', 'conduct_number')) {
            Schema::table('test_milling_reports', function (Blueprint $table): void {
                $table->unsignedInteger('conduct_number')->nullable()->after('form_type');
            });
        }

        if (! Schema::hasIndex('test_milling_reports', ['pile_id', 'form_type', 'conduct_number'], 'unique')) {
            Schema::table('test_milling_reports', function (Blueprint $table): void {
                $table->unique(['pile_id', 'form_type', 'conduct_number'], 'tm_reports_pile_type_conduct_unique');
            });
        }

        if (! Schema::hasIndex('test_milling_report_trials', ['test_milling_report_id', 'record_id'], 'unique')) {
            Schema::table('test_milling_report_trials', function (Blueprint $table): void {
                $table->unique(['test_milling_report_id', 'record_id'], 'tm_trials_report_record_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('test_milling_report_trials');
        Schema::dropIfExists('test_milling_reports');
    }
};
