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
            'piles_warehouse_id_number_unique' => 'warehouse_id',
            'piles_branch_warehouse_pile_unique' => 'branch_id',
        ];
        $newIndexes = [
            'piles_warehouse_active_number_unique',
            'piles_warehouse_number_cycle_unique',
        ];

        $existingIndexes = array_map('strtolower', Schema::getIndexListing('piles'));
        $hasBranchIdColumn = Schema::hasColumn('piles', 'branch_id');

        // Keep dedicated leftmost-column indexes for both the warehouse_id and
        // branch_id foreign keys before removing legacy composite unique indexes.
        // Without a dedicated branch_id index, MySQL rejects dropping
        // piles_branch_warehouse_pile_unique with error 1553.
        Schema::table('piles', function (Blueprint $table) use ($existingIndexes, $newIndexes, $hasBranchIdColumn): void {
            if (! in_array('piles_warehouse_id_index', $existingIndexes, true)) {
                $table->index('warehouse_id', 'piles_warehouse_id_index');
            }

            if ($hasBranchIdColumn && ! in_array('piles_branch_id_index', $existingIndexes, true)) {
                $table->index('branch_id', 'piles_branch_id_index');
            }

            if (! in_array($newIndexes[0], $existingIndexes, true)) {
                $table->unique(['warehouse_id', 'active_number'], $newIndexes[0]);
            }

            if (! in_array($newIndexes[1], $existingIndexes, true)) {
                $table->unique(['warehouse_id', 'number', 'cycle_number'], $newIndexes[1]);
            }
        });

        $existingIndexes = array_map('strtolower', Schema::getIndexListing('piles'));
        $indexesToDrop = array_filter(
            $oldIndexes,
            fn (string $column, string $index): bool => in_array(strtolower($index), $existingIndexes, true),
            ARRAY_FILTER_USE_BOTH,
        );

        if ($indexesToDrop !== []) {
            $driver = Schema::getConnection()->getDriverName();
            $droppedForeignKeys = [];

            // On MySQL/MariaDB, InnoDB may keep a foreign key bound to a legacy
            // composite unique index even after a replacement single-column index
            // is added. Temporarily dropping and restoring only the affected FK
            // constraints frees the old index without touching any row data.
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $protectedColumns = array_values(array_unique(array_values($indexesToDrop)));

                foreach (Schema::getForeignKeys('piles') as $foreignKey) {
                    $leadingColumn = $foreignKey['columns'][0] ?? null;

                    if (! in_array($leadingColumn, $protectedColumns, true)) {
                        continue;
                    }

                    Schema::table('piles', function (Blueprint $table) use ($foreignKey): void {
                        $table->dropForeign($foreignKey['name']);
                    });

                    $droppedForeignKeys[] = $foreignKey;
                }
            }

            try {
                foreach (array_keys($indexesToDrop) as $index) {
                    Schema::table('piles', function (Blueprint $table) use ($index): void {
                        $table->dropUnique($index);
                    });
                }
            } finally {
                foreach ($droppedForeignKeys as $foreignKey) {
                    Schema::table('piles', function (Blueprint $table) use ($foreignKey): void {
                        $foreign = $table->foreign($foreignKey['columns'], $foreignKey['name'])
                            ->references($foreignKey['foreign_columns'])
                            ->on($foreignKey['foreign_table']);

                        if (! empty($foreignKey['on_update'])) {
                            $foreign->onUpdate($foreignKey['on_update']);
                        }

                        if (! empty($foreignKey['on_delete'])) {
                            $foreign->onDelete($foreignKey['on_delete']);
                        }
                    });
                }
            }
        }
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
