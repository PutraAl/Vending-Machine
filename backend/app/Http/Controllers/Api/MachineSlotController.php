<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMachineSlotRequest;
use App\Http\Requests\UpdateMachineSlotRequest;
use App\Http\Requests\UpdateMachineSlotStockRequest;
use App\Models\Machine;
use App\Models\MachineSlot;
use App\Services\BatchInventoryService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MachineSlotController extends Controller
{
    public function __construct(
        private readonly BatchInventoryService $batchInventoryService
    ) {
    }
    public function index(
        Request $request,
        Machine $machine
    ): JsonResponse {
        $slots = $machine->slots()
            ->with('product')
            ->when(
                $request->filled('search'),
                function ($query) use ($request) {
                    $search = $request->string('search');

                    $query->where(function ($query) use ($search) {
                        $query
                            ->where(
                                'slot_code',
                                'ILIKE',
                                '%' . $search . '%'
                            )
                            ->orWhereHas(
                                'product',
                                function ($query) use ($search) {
                                    $query->where(
                                        'name',
                                        'ILIKE',
                                        '%' . $search . '%'
                                    );
                                }
                            );
                    });
                }
            )
            ->orderBy('slot_code')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Machine slots retrieved successfully',
            'data' => $slots,
        ]);
    }

    public function store(
        StoreMachineSlotRequest $request,
        Machine $machine
    ): JsonResponse {
        $data = $request->validated();

        $data['machine_id'] = $machine->id;

        try {
            $slot = DB::transaction(function () use ($data, $request) {
                $created = MachineSlot::create($data);

                $this->batchInventoryService->syncSlotBatches(
                    $created,
                    $request->user()?->id,
                    'OPENING_BALANCE'
                );

                return $created;
            });
        } catch (QueryException $exception) {
            if (in_array($exception->getCode(), ['23000', '23505'], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Slot code already exists on this machine.',
                ], 409);
            }

            throw $exception;
        }

        $slot->load('product');

        return response()->json([
            'success' => true,
            'message' => 'Machine slot created successfully',
            'data' => $slot,
        ], 201);
    }

    public function show(
        Machine $machine,
        MachineSlot $slot
    ): JsonResponse {
        $slot->load('product');

        return response()->json([
            'success' => true,
            'message' => 'Machine slot retrieved successfully',
            'data' => $slot,
        ]);
    }

    public function update(
        UpdateMachineSlotRequest $request,
        Machine $machine,
        MachineSlot $slot
    ): JsonResponse {
        $data = $request->validated();

        try {
            DB::transaction(function () use ($slot, $data, $request) {
                $lockedSlot = MachineSlot::query()
                    ->whereKey($slot->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedSlot->update($data);

                $this->batchInventoryService->syncSlotBatches(
                    $lockedSlot->fresh(),
                    $request->user()?->id,
                    'COMPLETED'
                );
            });
        } catch (QueryException $exception) {
            if (in_array($exception->getCode(), ['23000', '23505'], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Slot code already exists on this machine.',
                ], 409);
            }

            throw $exception;
        }

        $slot->load('product');

        return response()->json([
            'success' => true,
            'message' => 'Machine slot updated successfully',
            'data' => $slot->fresh('product'),
        ]);
    }

    public function destroy(
        Machine $machine,
        MachineSlot $slot
    ): JsonResponse {
        if (
            $slot->orderItems()->exists()
            || $slot->dispenses()->exists()
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Machine slot cannot be deleted because it has related transaction data.',
            ], 409);
        }

        $slot->delete();

        return response()->json([
            'success' => true,
            'message' => 'Machine slot deleted successfully',
            'data' => null,
        ]);
    }

    public function updateStock(
        UpdateMachineSlotStockRequest $request,
        Machine $machine,
        MachineSlot $slot
    ): JsonResponse {
        $newCurrentQty = (int) $request->validated()['current_qty'];

        $updatedSlot = DB::transaction(function () use (
            $machine,
            $slot,
            $newCurrentQty
        ) {
            $lockedSlot = MachineSlot::query()
                ->where('machine_id', $machine->id)
                ->whereKey($slot->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($newCurrentQty > $lockedSlot->capacity) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'Current quantity cannot exceed slot capacity.',
                    'errors' => [
                        'current_qty' => [
                            'Current quantity cannot exceed capacity.',
                        ],
                    ],
                ], 422));
            }

            /*
         * current_qty = physical stock in the machine.
         * hold_qty is reserved by active orders and must not
         * be changed manually here.
         */
            if ($newCurrentQty < $lockedSlot->hold_qty) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'Current quantity cannot be lower than held quantity.',
                    'errors' => [
                        'current_qty' => [
                            'Current quantity cannot be lower than hold quantity.',
                        ],
                    ],
                ], 422));
            }

            $lockedSlot->update([
                'current_qty' => $newCurrentQty,
            ]);

            $this->batchInventoryService->syncSlotBatches(
                $lockedSlot->fresh(),
                $request->user()?->id,
                'COMPLETED'
            );

            return $lockedSlot->fresh('product');
        });

        return response()->json([
            'success' => true,
            'message' => 'Current stock updated successfully',
            'data' => $updatedSlot,
        ]);
    }
}
