<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Pile;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    /** Invalidate an approved GMR without deleting its approval or milling history. */
    public function invalidateApprovedGmr(Pile $pile, User $actor, string $reason, ?string $ipAddress): Pile
    {
        return DB::transaction(function () use ($pile, $actor, $reason, $ipAddress): Pile {
            $lockedPile = Pile::query()
                ->with(['branch:id,name', 'warehouse:id,branch_id,name'])
                ->whereKey($pile->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPile->gmr_status !== 'approved') {
                throw ValidationException::withMessages([
                    'pile_id' => 'Only a Central Office approved GMR can be marked invalid.',
                ]);
            }

            if ($lockedPile->isGmrVoided()) {
                throw ValidationException::withMessages([
                    'pile_id' => 'This GMR has already been marked invalid.',
                ]);
            }

            if ($lockedPile->millings()->whereIn('status', ['assigned', 'ongoing'])->exists()) {
                throw ValidationException::withMessages([
                    'pile_id' => 'Cancel or complete the active milling before marking this GMR invalid.',
                ]);
            }

            $lockedPile->forceFill([
                'gmr_voided_at' => now(),
                'gmr_voided_by' => $actor->getKey(),
                'gmr_void_reason' => trim($reason),
                'active_number' => null,
            ])->save();

            AuditLog::create([
                'module' => 'gmr',
                'action' => 'GMR_INVALIDATED',
                'description' => 'Administrator marked an approved GMR invalid and closed its pile cycle.',
                'branch_id' => $lockedPile->branch_id ?? $lockedPile->warehouse?->branch_id,
                'branch_name' => $lockedPile->branch?->name ?? $lockedPile->warehouse?->branch?->name,
                'ip_address' => $ipAddress,
                'user_id' => $actor->getKey(),
                'role' => $actor->role,
                'pile_id' => $lockedPile->getKey(),
                'auditable_type' => Pile::class,
                'auditable_id' => $lockedPile->getKey(),
                'metadata' => [
                    'pile_number' => $lockedPile->pile_number ?? $lockedPile->number,
                    'cycle_number' => $lockedPile->cycle_number,
                    'reason' => trim($reason),
                    'had_completed_milling' => $lockedPile->isArchived(),
                ],
            ]);

            return $lockedPile;
        });
    }
}
