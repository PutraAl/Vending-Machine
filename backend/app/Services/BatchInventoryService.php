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
}
