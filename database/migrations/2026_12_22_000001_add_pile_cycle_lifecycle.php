<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $missingColumns = [];

        if (! Schema::hasColumn('piles', 'cycle_number')) {
            $missingColumns[] = 'cycle_number';
        }

        if (! Schema::hasColumn('piles', 'active_number')) {
            $missingColumns[] = 'active_number';
        }

        if (! Schema::hasColumn('piles', 'archived_at')) {
            $missingColumns[] = 'archived_at';
        }

        if ($missingColumns !== []) {
            Schema::table('piles', function (Blueprint $table) use ($missingColumns): void {
                if (in_array('cycle_number', $missingColumns, true)) {
                    $table->unsignedInteger('cycle_number')->default(1)->after('number');
                }

                if (in_array('active_number', $missingColumns, true)) {
                    $table->string('active_number', 50)->nullable()->after('cycle_number');
                }

                if (in_array('archived_at', $missingColumns, true)) {
                    $table->timestamp('archived_at')->nullable()->after('gmr_locked_at');
                }
            });
        }

        // Backfill only rows the original migration has not already processed.
        // This keeps retries from reopening archived rows or replacing cycle data.
        $activePileBackfill = DB::table('piles')
            ->whereNull('active_number')
            ->whereNull('archived_at');

        if (Schema::hasColumn('piles', 'gmr_voided_at')) {
            $activePileBackfill->whereNull('gmr_voided_at');
        }

        $activePileBackfill->update(['active_number' => DB::raw('number')]);

        $completedPileIds = DB::table('millings')
            ->select('pile_id')
            ->where('status', 'completed');
        $activePileIds = DB::table('millings')
            ->select('pile_id')
            ->whereIn('status', ['assigned', 'ongoing']);

        DB::table('piles')
            ->whereIn('id', $completedPileIds)
            ->whereNotIn('id', $activePileIds)
            ->whereNull('archived_at')
            ->update(['archived_at' => now(), 'active_number' => null]);

        $oldIndexes = [
            'piles_warehouse_id_number_unique',
            'piles_branch_warehouse_pile_unique',
        ];
        $newIndexes = [
            'piles_warehouse_active_number_unique',
            'piles_warehouse_number_cycle_unique',
        ];

        $existingIndexes = Schema::getIndexListing('piles');

        // Keep a dedicated leftmost-column index for the warehouse foreign key
        // before removing the legacy composite unique index. Some MySQL
        // installations keep the FK bound to that legacy index during a swap.
        Schema::table('piles', function (Blueprint $table) use ($existingIndexes, $newIndexes): void {
            if (! in_array('piles_warehouse_id_index', $existingIndexes, true)) {
                $table->index('warehouse_id', 'piles_warehouse_id_index');
            }

            if (! in_array($newIndexes[0], $existingIndexes, true)) {
                $table->unique(['warehouse_id', 'active_number'], $newIndexes[0]);
            }

            if (! in_array($newIndexes[1], $existingIndexes, true)) {
                $table->unique(['warehouse_id', 'number', 'cycle_number'], $newIndexes[1]);
            }
        });

        $existingIndexes = Schema::getIndexListing('piles');

        Schema::table('piles', function (Blueprint $table) use ($existingIndexes, $oldIndexes): void {
            foreach ($oldIndexes as $index) {
                if (in_array($index, $existingIndexes, true)) {
                    $table->dropUnique($index);
                }
            }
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
