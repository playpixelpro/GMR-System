<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('piles', function (Blueprint $table): void {
            $table->unsignedInteger('cycle_number')->default(1)->after('number');
            $table->string('active_number', 50)->nullable()->after('cycle_number');
            $table->timestamp('archived_at')->nullable()->after('gmr_locked_at');
        });

        // Existing rows are the first cycle. Completed records with no active
        // milling are archived immediately while preserving all history.
        DB::table('piles')->update(['active_number' => DB::raw('number')]);

        $completedPileIds = DB::table('millings')
            ->select('pile_id')
            ->where('status', 'completed');
        $activePileIds = DB::table('millings')
            ->select('pile_id')
            ->whereIn('status', ['assigned', 'ongoing']);

        DB::table('piles')
            ->whereIn('id', $completedPileIds)
            ->whereNotIn('id', $activePileIds)
            ->update(['archived_at' => now(), 'active_number' => null]);

        Schema::table('piles', function (Blueprint $table): void {
            $table->dropUnique('piles_warehouse_id_number_unique');
            $table->dropUnique('piles_branch_warehouse_pile_unique');
            $table->unique(['warehouse_id', 'active_number'], 'piles_warehouse_active_number_unique');
            $table->unique(['warehouse_id', 'number', 'cycle_number'], 'piles_warehouse_number_cycle_unique');
        });
    }

    public function down(): void
    {
        Schema::table('piles', function (Blueprint $table): void {
            $table->dropUnique('piles_warehouse_active_number_unique');
            $table->dropUnique('piles_warehouse_number_cycle_unique');
            $table->unique(['warehouse_id', 'number'], 'piles_warehouse_id_number_unique');
            $table->unique(['branch_id', 'warehouse_id', 'pile_number'], 'piles_branch_warehouse_pile_unique');
            $table->dropColumn(['cycle_number', 'active_number', 'archived_at']);
        });
    }
};
