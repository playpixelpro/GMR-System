<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $missingColumns = [];

        foreach (['gmr_voided_at', 'gmr_voided_by', 'gmr_void_reason'] as $column) {
            if (! Schema::hasColumn('piles', $column)) {
                $missingColumns[] = $column;
            }
        }

        if ($missingColumns !== []) {
            Schema::table('piles', function (Blueprint $table) use ($missingColumns): void {
                if (in_array('gmr_voided_at', $missingColumns, true)) {
                    $table->timestamp('gmr_voided_at')->nullable()->after('gmr_locked_at');
                }

                if (in_array('gmr_voided_by', $missingColumns, true)) {
                    $table->foreignId('gmr_voided_by')->nullable()->after('gmr_voided_at');
                }

                if (in_array('gmr_void_reason', $missingColumns, true)) {
                    $table->text('gmr_void_reason')->nullable()->after('gmr_voided_by');
                }
            });
        }

        if (Schema::hasColumn('piles', 'gmr_voided_by') && ! Schema::hasForeignKey('piles', ['gmr_voided_by'])) {
            Schema::table('piles', function (Blueprint $table): void {
                $table->foreign('gmr_voided_by', 'piles_gmr_voided_by_foreign')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('piles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('gmr_voided_by');
            $table->dropColumn(['gmr_voided_at', 'gmr_void_reason']);
        });
    }
};
