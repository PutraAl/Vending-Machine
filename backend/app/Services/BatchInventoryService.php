<?php

namespace App\Services;

use App\Models\MachineSlot;
use App\Models\MachineSlotBatch;
use App\Models\OrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BatchInventoryService
{
    /**
     * Reserve products from batches using FEFO.
     */
    public function reserveForOrderItem(
        OrderItem $item,
        MachineSlot $slot
    ): void {
        if (
            (int) $item->slot_id !== (int) $slot->id ||
            (int) $item->product_id !== (int) $slot->product_id
        ) {
            throw ValidationException::withMessages([
                'batch' => ['Order item does not match machine slot.'],
            ]);
        }

        $alreadyAllocated = (int) $item
            ->batchAllocations()
            ->sum('quantity');

        $remaining = (int) $item->quantity - $alreadyAllocated;

        if ($remaining < 0) {
            throw ValidationException::withMessages([
                'batch' => ['Batch allocation exceeds order quantity.'],
            ]);
        }

        if ($remaining === 0) {
            return;
        }

        $batches = MachineSlotBatch::query()
            ->where('machine_id', $slot->machine_id)
            ->where('slot_id', $slot->id)
            ->where('product_id', $item->product_id)
            ->whereIn('restock_status', [
                'COMPLETED',
                'OPENING_BALANCE',
            ])
            ->whereColumn(
                'quantity_remaining',
                '>',
                'quantity_reserved'
            )
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            // FEFO: earliest expiration first.
            ->orderByRaw(
                'CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END'
            )
            ->orderBy('expires_at')
            ->orderBy('filled_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($batches as $batch) {
            $available = $batch->availableQuantity();

            if ($available <= 0) {
                continue;
            }

            $allocated = min($available, $remaining);

            $batch->increment(
                'quantity_reserved',
                $allocated
            );

            $item->batchAllocations()->create([
                'batch_id' => $batch->id,
                'quantity' => $allocated,
            ]);

            $remaining -= $allocated;

            if ($remaining === 0) {
                break;
            }
        }

        if ($remaining > 0) {
            $hasExpiredStock = MachineSlotBatch::query()
                ->where('machine_id', $slot->machine_id)
                ->where('slot_id', $slot->id)
                ->where('product_id', $item->product_id)
                ->whereIn('restock_status', [
                    'COMPLETED',
                    'OPENING_BALANCE',
                ])
                ->where('quantity_remaining', '>', 0)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now())
                ->exists();

            if ($hasExpiredStock) {
                throw ValidationException::withMessages([
                    'batch' => [
                        'Stok pada slot ini sudah melewati masa simpan (kedaluwarsa). Silakan hubungi operator untuk restok.',
                    ],
                ]);
            }

            throw ValidationException::withMessages([
                'batch' => [
                    'Insufficient batch stock. Check the batch inventory for this slot.',
                ],
            ]);
        }
    }

    /**
     * Consume physical batch stock after successful dispense.
     */
    public function consumeForOrderItem(
        OrderItem $item
    ): void {
        $allocations = $item->batchAllocations()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $allocatedTotal = (int) $allocations->sum('quantity');

        if ($allocatedTotal !== (int) $item->quantity) {
            throw ValidationException::withMessages([
                'batch' => [
                    'Batch allocation is incomplete. Cannot complete dispense.',
                ],
            ]);
        }

        foreach ($allocations as $allocation) {
            $batch = MachineSlotBatch::query()
                ->whereKey($allocation->batch_id)
                ->lockForUpdate()
                ->firstOrFail();

            $quantity = (int) $allocation->quantity;

            if (
                $batch->quantity_remaining < $quantity ||
                $batch->quantity_reserved < $quantity
            ) {
                throw ValidationException::withMessages([
                    'batch' => [
                        "Insufficient reserved stock in batch {$batch->id}.",
                    ],
                ]);
            }

            $batch->decrement(
                'quantity_remaining',
                $quantity
            );

            $batch->decrement(
                'quantity_reserved',
                $quantity
            );
        }
    }

    /**
     * Release batch reservation after failed dispense.
     * Physical quantity remains unchanged.
     */
    public function releaseForOrderItem(
        OrderItem $item
    ): void {
        $allocations = $item->batchAllocations()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        // Compatible with older orders that have no batch allocation.
        if ($allocations->isEmpty()) {
            return;
        }

        $allocatedTotal = (int) $allocations->sum('quantity');

        if ($allocatedTotal !== (int) $item->quantity) {
            throw ValidationException::withMessages([
                'batch' => [
                    'Batch allocation is incomplete. Cannot release reservation.',
                ],
            ]);
        }

        foreach ($allocations as $allocation) {
            $batch = MachineSlotBatch::query()
                ->whereKey($allocation->batch_id)
                ->lockForUpdate()
                ->firstOrFail();

            $quantity = (int) $allocation->quantity;

            if ($batch->quantity_reserved < $quantity) {
                throw ValidationException::withMessages([
                    'batch' => [
                        "Invalid reserved quantity in batch {$batch->id}.",
                    ],
                ]);
            }

            $batch->decrement(
                'quantity_reserved',
                $quantity
            );
        }
    }

    /**
     * Keep active non-expired batches aligned with the slot's physical current_qty.
     * Returns net quantity added (positive) or reduced (negative).
     */
    public function syncSlotBatches(
        MachineSlot $slot,
        ?int $performedBy = null,
        string $restockStatus = 'COMPLETED'
    ): int {
        $now = now();

        // Clear unreserved stock from batches assigned to a previous product on this slot.
        $mismatchedBatches = MachineSlotBatch::query()
            ->where('slot_id', $slot->id)
            ->where('product_id', '!=', $slot->product_id)
            ->whereIn('restock_status', [
                'COMPLETED',
                'OPENING_BALANCE',
            ])
            ->whereColumn('quantity_remaining', '>', 'quantity_reserved')
            ->lockForUpdate()
            ->get();

        foreach ($mismatchedBatches as $batch) {
            $batch->update([
                'quantity_remaining' => $batch->quantity_reserved,
            ]);
        }

        $activeBatches = MachineSlotBatch::query()
            ->where('machine_id', $slot->machine_id)
            ->where('slot_id', $slot->id)
            ->where('product_id', $slot->product_id)
            ->whereIn('restock_status', [
                'COMPLETED',
                'OPENING_BALANCE',
            ])
            ->where('quantity_remaining', '>', 0)
            ->where(function ($query) use ($now) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', $now);
            })
            ->orderByDesc('filled_at')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        $batchRemaining = (int) $activeBatches->sum('quantity_remaining');
        $diff = (int) $slot->current_qty - $batchRemaining;

        if ($diff > 0) {
            $shelfLife = (int) config('vending.default_shelf_life_minutes', 1440);

            MachineSlotBatch::create([
                'machine_id' => $slot->machine_id,
                'slot_id' => $slot->id,
                'product_id' => $slot->product_id,
                'quantity_added' => $diff,
                'quantity_remaining' => $diff,
                'quantity_reserved' => 0,
                'filled_at' => $now,
                'shelf_life_minutes' => $shelfLife > 0 ? $shelfLife : null,
                'expires_at' => $shelfLife > 0
                    ? $now->copy()->addMinutes($shelfLife)
                    : null,
                'restock_status' => $restockStatus,
                'performed_by' => $performedBy,
            ]);
        } elseif ($diff < 0) {
            $toReduce = abs($diff);

            foreach ($activeBatches as $batch) {
                $reducible = max(
                    0,
                    (int) $batch->quantity_remaining - (int) $batch->quantity_reserved
                );

                if ($reducible <= 0) {
                    continue;
                }

                $reduction = min($reducible, $toReduce);

                $batch->decrement('quantity_remaining', $reduction);
                $toReduce -= $reduction;

                if ($toReduce === 0) {
                    break;
                }
            }
        }

        return $diff;
    }

    /**
     * Clear unreserved stock on expired batches for a slot and create fresh opening batch(es).
     */
    public function refreshExpiredBatchesForSlot(
        MachineSlot $slot,
        ?int $performedBy = null
    ): int {
        $now = now();

        $expiredBatches = MachineSlotBatch::query()
            ->where('machine_id', $slot->machine_id)
            ->where('slot_id', $slot->id)
            ->whereIn('restock_status', [
                'COMPLETED',
                'OPENING_BALANCE',
            ])
            ->whereColumn('quantity_remaining', '>', 'quantity_reserved')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->lockForUpdate()
            ->get();

        foreach ($expiredBatches as $batch) {
            $batch->update([
                'quantity_remaining' => $batch->quantity_reserved,
            ]);
        }

        return $this->syncSlotBatches($slot, $performedBy, 'OPENING_BALANCE');
    }

    /**
     * Restock or replace stock on a locked slot with a fresh shelf-life batch.
     */
    public function restockSlot(
        MachineSlot $slot,
        int $quantity,
        ?int $shelfLifeMinutes = null,
        string $mode = 'replace',
        ?int $performedBy = null
    ): MachineSlotBatch {
        $now = now();
        $shelfLife = (int) ($shelfLifeMinutes ?: config('vending.default_shelf_life_minutes', 1440));
        $expiresAt = $shelfLife > 0 ? $now->copy()->addMinutes($shelfLife) : null;

        // Clear unreserved stock on expired batches first.
        $expiredBatches = MachineSlotBatch::query()
            ->where('machine_id', $slot->machine_id)
            ->where('slot_id', $slot->id)
            ->whereIn('restock_status', [
                'COMPLETED',
                'OPENING_BALANCE',
            ])
            ->whereColumn('quantity_remaining', '>', 'quantity_reserved')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->lockForUpdate()
            ->get();

        $expiredCleared = 0;

        foreach ($expiredBatches as $batch) {
            $cleared = max(0, (int) $batch->quantity_remaining - (int) $batch->quantity_reserved);
            $expiredCleared += $cleared;

            $batch->update([
                'quantity_remaining' => $batch->quantity_reserved,
            ]);
        }

        if ($mode === 'replace') {
            if ($quantity > $slot->capacity) {
                throw ValidationException::withMessages([
                    'quantity' => ['Jumlah stok baru tidak boleh melebihi kapasitas slot.'],
                ]);
            }

            if ($quantity < $slot->hold_qty) {
                throw ValidationException::withMessages([
                    'quantity' => ['Jumlah stok baru tidak boleh lebih rendah dari stok yang sedang direservasi.'],
                ]);
            }

            $newBatchQty = $quantity - (int) $slot->hold_qty;

            if ($newBatchQty < 1) {
                throw ValidationException::withMessages([
                    'quantity' => ['Jumlah stok baru harus lebih besar dari stok yang sedang direservasi untuk membuat batch baru.'],
                ]);
            }

            $otherActiveBatches = MachineSlotBatch::query()
                ->where('machine_id', $slot->machine_id)
                ->where('slot_id', $slot->id)
                ->whereIn('restock_status', [
                    'COMPLETED',
                    'OPENING_BALANCE',
                ])
                ->whereColumn('quantity_remaining', '>', 'quantity_reserved')
                ->lockForUpdate()
                ->get();

            foreach ($otherActiveBatches as $batch) {
                $batch->update([
                    'quantity_remaining' => $batch->quantity_reserved,
                ]);
            }

            $slot->update([
                'current_qty' => $quantity,
            ]);

            return MachineSlotBatch::create([
                'machine_id' => $slot->machine_id,
                'slot_id' => $slot->id,
                'product_id' => $slot->product_id,
                'quantity_added' => $newBatchQty,
                'quantity_remaining' => $newBatchQty,
                'quantity_reserved' => 0,
                'filled_at' => $now,
                'shelf_life_minutes' => $shelfLife > 0 ? $shelfLife : null,
                'expires_at' => $expiresAt,
                'restock_status' => 'COMPLETED',
                'performed_by' => $performedBy,
            ]);
        }

        // mode === 'add'
        $baseQty = max((int) $slot->hold_qty, (int) $slot->current_qty - $expiredCleared);
        $newTotal = $baseQty + $quantity;

        if ($newTotal > $slot->capacity) {
            throw ValidationException::withMessages([
                'quantity' => ['Jumlah tambahan melebihi kapasitas slot.'],
            ]);
        }

        $slot->update([
            'current_qty' => $newTotal,
        ]);

        return MachineSlotBatch::create([
            'machine_id' => $slot->machine_id,
            'slot_id' => $slot->id,
            'product_id' => $slot->product_id,
            'quantity_added' => $quantity,
            'quantity_remaining' => $quantity,
            'quantity_reserved' => 0,
            'filled_at' => $now,
            'shelf_life_minutes' => $shelfLife > 0 ? $shelfLife : null,
            'expires_at' => $expiresAt,
            'restock_status' => 'COMPLETED',
            'performed_by' => $performedBy,
        ]);
    }
}
