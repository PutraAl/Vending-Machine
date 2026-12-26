<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\MachineSlot;
use App\Models\MachineSlotBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RestockController extends Controller
{
    /**
     * Get restock history for a vending machine.
     * Optional filter: slot_id
     */
    public function index(
        Request $request,
        Machine $machine
    ): JsonResponse {
        $validated = $request->validate([
            'slot_id' => [
                'nullable',
                'integer',
            ],
            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $restocks = MachineSlotBatch::query()
            ->with([
                'slot:id,machine_id,slot_code',
                'product:id,name',
                'performer:id,name',
            ])
            ->where('machine_id', $machine->id)
            ->when(
                !empty($validated['slot_id']),
                fn ($query) => $query->where(
                    'slot_id',
                    $validated['slot_id']
                )
            )
            ->latest('filled_at')
            ->paginate($validated['per_page'] ?? 15)
            ->through(fn ($b) => [
                'id' => $b->id,
                'machine_id' => $b->machine_id,
                'slot_id' => $b->slot_id,
                'slot_code' => $b->slot?->slot_code,
                'product_id' => $b->product_id,
                'product_name' => $b->product?->name,
                'quantity' => $b->quantity_added,
                'restocked_at' => $b->filled_at,
                'status' => strtolower($b->restock_status),
                'performed_by' => $b->performer?->name,
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Restock history retrieved successfully.',
            'data' => $restocks,
        ]);
    }

    /**
     * Shelf-life status of each slot batch still holding stock.
     */
    public function shelfLife(
        Request $request,
        Machine $machine
    ): JsonResponse {
        $validated = $request->validate([
            'slot_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:safe,near_expiry,expired'],
        ]);

        $now = now();

        $items = MachineSlotBatch::query()
            ->with(['slot:id,machine_id,slot_code', 'product:id,name'])
            ->where('machine_id', $machine->id)
            ->where('quantity_remaining', '>', 0)
            ->when(
                !empty($validated['slot_id']),
                fn ($q) => $q->where('slot_id', $validated['slot_id'])
            )
            ->orderBy('expires_at')
            ->get()
            ->map(function ($b) use ($now) {
                return [
                    'batch_id' => $b->id,
                    'slot_id' => $b->slot_id,
                    'slot_code' => $b->slot?->slot_code,
                    'product_name' => $b->product?->name,
                    'quantity_remaining' => $b->quantity_remaining,
                    'filled_at' => $b->filled_at,
                    'shelf_life_minutes' => $b->shelf_life_minutes,
                    'expires_at' => $b->expires_at,
                    'remaining_seconds' => $b->remainingSeconds($now),
                    'status' => $b->shelfLifeStatus($now),
                ];
            })
            ->when(
                !empty($validated['status']),
                fn ($c) => $c->where('status', $validated['status'])
            )
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Shelf life retrieved successfully.',
            'data' => $items,
        ]);
    }

    /**
     * Record a new restock operation.
     */
    public function store(
        Request $request,
        Machine $machine,
        MachineSlot $slot
    ): JsonResponse {
        abort_unless(
            (int) $slot->machine_id === (int) $machine->id,
            404
        );

        $validated = $request->validate([
            'quantity' => [
                'required',
                'integer',
                'min:1',
            ],
            'shelf_life_minutes' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        $shelfLife = (int) ($validated['shelf_life_minutes']
            ?? config('vending.default_shelf_life_minutes'));

        $quantity = (int) $validated['quantity'];

        $batch = DB::transaction(function () use (
            $machine,
            $slot,
            $quantity,
            $request,
            $shelfLife
        ) {
            $lockedSlot = MachineSlot::query()
                ->where('machine_id', $machine->id)
                ->whereKey($slot->id)
                ->lockForUpdate()
                ->firstOrFail();

            $newQuantity = $lockedSlot->current_qty + $quantity;

            if ($newQuantity > $lockedSlot->capacity) {
                throw ValidationException::withMessages([
                    'quantity' => [
                        'Restock quantity exceeds slot capacity.',
                    ],
                ]);
            }

            // Update physical stock.
            $lockedSlot->increment(
                'current_qty',
                $quantity
            );

            // Create a new batch for this restock.
            $filledAt = now();

            return MachineSlotBatch::create([
                'machine_id' => $machine->id,
                'slot_id' => $lockedSlot->id,
                'product_id' => $lockedSlot->product_id,
                'quantity_added' => $quantity,
                'quantity_remaining' => $quantity,
                'quantity_reserved' => 0,
                'filled_at' => $filledAt,
                'shelf_life_minutes' => $shelfLife > 0 ? $shelfLife : null,
                'expires_at' => $shelfLife > 0
                    ? $filledAt->copy()->addMinutes($shelfLife)
                    : null,
                'restock_status' => 'COMPLETED',
                'performed_by' => $request->user()->id,
            ]);
        });

        $batch->load([
            'slot',
            'product',
            'performer',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Restock recorded successfully.',
            'data' => $batch,
        ], 201);
    }
}
