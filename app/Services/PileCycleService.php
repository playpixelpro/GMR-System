<?php

namespace App\Services;

use App\Models\Pile;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

class PileCycleService
{
    /** Return the active record or create the next cycle after archive. */
    public function findOrCreateActive(Warehouse $warehouse, string $number, array $details = []): Pile
    {
        $number = trim($number);

        return DB::transaction(function () use ($warehouse, $number, $details): Pile {
            $lockedWarehouse = Warehouse::query()->whereKey($warehouse->getKey())->lockForUpdate()->firstOrFail();
            $active = Pile::query()
                ->where('warehouse_id', $lockedWarehouse->getKey())
                ->where('active_number', $number)
                ->lockForUpdate()
                ->first();

            if ($active) {
                return $active;
            }

            $cycleNumber = (int) Pile::query()
                ->where('warehouse_id', $lockedWarehouse->getKey())
                ->where('number', $number)
                ->max('cycle_number') + 1;

            return Pile::create(array_merge($details, [
                'branch_id' => $lockedWarehouse->branch_id,
                'warehouse_id' => $lockedWarehouse->getKey(),
                'number' => $number,
                'pile_number' => $number,
                'cycle_number' => $cycleNumber,
                'active_number' => $number,
                'archived_at' => null,
            ]));
        });
    }

    /** Archive after completion only when no active milling remains. */
    public function archiveCompletedCycle(Pile $pile): bool
    {
        return DB::transaction(function () use ($pile): bool {
            $lockedPile = Pile::query()->whereKey($pile->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedPile->archived_at !== null || $lockedPile->millings()->whereIn('status', ['assigned', 'ongoing'])->exists()) {
                return false;
            }

            $lockedPile->forceFill([
                'archived_at' => now(),
                'active_number' => null,
            ])->save();

            return true;
        });
    }
}
