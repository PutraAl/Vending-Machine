<?php

namespace App\Services;

use App\Models\Dispense;
use App\Models\Machine;
use App\Models\MachineSlot;
use App\Models\Order;
use App\Models\Telemetry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DispenseService
{
    public function __construct(
        private readonly MqttService $mqttService,
        private readonly BatchInventoryService $batchInventoryService
    ) {}

    public function startDispense(Order $order): Dispense
    {
        $dispense = DB::transaction(function () use ($order) {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status !== 'READY_TO_DISPENSE') {
                throw ValidationException::withMessages([
                    'order' => [
                        "Order cannot be dispensed from status {$lockedOrder->status}.",
                    ],
                ]);
            }


            // Get the latest temperature telemetry for this machine.
            $isSimulator = (bool) $lockedOrder->machine?->isAlwaysOnlineSimulator();

            $temperatureTelemetry = $lockedOrder->machine
                ->telemetries()
                ->whereNotNull('temperature')
                ->latest('created_at')
                ->first();

            // Reject stale temperature telemetry based on configured threshold.
            $staleSeconds = max(5, (int) config('vending.temperature_stale_seconds', 30));
            $hasFreshTelemetry = $temperatureTelemetry !== null
                && $temperatureTelemetry->created_at !== null
                && $temperatureTelemetry->created_at->gte(now()->subSeconds($staleSeconds));

            if ($isSimulator) {
                $temperature = $hasFreshTelemetry
                    ? (float) $temperatureTelemetry->temperature
                    : $lockedOrder->machine->simulatorSafeTemperature();
            } else {
                if (
                    ! $temperatureTelemetry
                    || ! $temperatureTelemetry->created_at
                ) {
                    throw ValidationException::withMessages([
                        'temperature' => [
                            'Cannot dispense because temperature telemetry is unavailable.',
                        ],
                    ]);
                }

                if (! $hasFreshTelemetry) {
                    throw ValidationException::withMessages([
                        'temperature' => [
                            'Cannot dispense because temperature telemetry is stale.',
                        ],
                    ]);
                }

                $temperature = (float) $temperatureTelemetry->temperature;
            }

            $threshold = (float) $lockedOrder->machine->temperature_threshold;

            // The configured threshold is the maximum permitted temperature.
            if (
                ! is_finite($temperature)
                || $temperature > $threshold
            ) {
                throw ValidationException::withMessages([
                    'temperature' => [
                        'Machine temperature exceeds the allowed threshold.',
                    ],
                ]);
            }

            $existingDispense = Dispense::query()
                ->where('order_id', $lockedOrder->id)
                ->whereIn('status', [
                    'PENDING',
                    'DISPENSING',
                    'COMPLETED',
                ])
                ->exists();

            if ($existingDispense) {
                throw ValidationException::withMessages([
                    'order' => [
                        'This order already has a dispense process.',
                    ],
                ]);
            }

            if ($lockedOrder->items->count() !== 1) {
                throw ValidationException::withMessages([
                    'order' => [
                        'The current dispensing flow supports one order item at a time.',
                    ],
                ]);
            }

            $item = $lockedOrder->items->first();

            $slot = MachineSlot::query()
                ->whereKey($item->slot_id)
                ->where('machine_id', $lockedOrder->machine_id)
                ->lockForUpdate()
                ->first();

            if (! $slot) {
                throw ValidationException::withMessages([
                    'slot' => [
                        'Machine slot not found.',
                    ],
                ]);
            }

            if ($slot->hold_qty < $item->quantity) {
                throw ValidationException::withMessages([
                    'stock' => [
                        'The reserved stock for this order is no longer available.',
                    ],
                ]);
            }
            $this->batchInventoryService->reserveForOrderItem(
                $item,
                $slot
            );

            $dispense = Dispense::create([
                'order_id' => $lockedOrder->id,
                'machine_id' => $lockedOrder->machine_id,
                'slot_id' => $slot->id,
                'status' => 'DISPENSING',
                'started_at' => now(),
            ]);

            $lockedOrder->update([
                'status' => 'DISPENSING',
            ]);

            return $dispense->fresh([
                'order',
                'machine',
                'slot.product',
            ]);
        });

        if (
            $dispense->machine?->isAlwaysOnlineSimulator()
            && (bool) config('vending.simulator_auto_dispense', true)
        ) {
            Telemetry::create([
                'machine_id' => $dispense->machine_id,
                'temperature' => $dispense->machine->simulatorSafeTemperature(),
                'state' => 'DISPENSING',
                'door_status' => 'CLOSED',
                'created_at' => now(),
            ]);

            if ((int) config('vending.simulator_dispense_delay_seconds', 2) <= 0) {
                $dispense = $this->completeDispense($dispense);

                Telemetry::create([
                    'machine_id' => $dispense->machine_id,
                    'temperature' => $dispense->machine->simulatorSafeTemperature(),
                    'state' => 'IDLE',
                    'door_status' => 'CLOSED',
                    'created_at' => now(),
                ]);
            }

            return $dispense;
        }

        try {
            $this->mqttService->publishDispenseCommand(
                $dispense->id,
                (int) $dispense->machine_id,
                $dispense->slot->slot_code,
                $dispense->order->items->first()->quantity,
                $dispense->machine?->device_uid
            );
        } catch (\Throwable $exception) {
            try {
                $this->failDispense($dispense);
            } catch (\Throwable $failureException) {
                report($failureException);
            }

            throw $exception;
        }

        return $dispense;
    }

    public function completeDispense(
        Dispense $dispense
    ): Dispense {
        return DB::transaction(function () use ($dispense) {
            $lockedDispense = Dispense::query()
                ->whereKey($dispense->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDispense->status === 'COMPLETED') {
                return $lockedDispense->fresh([
                    'order',
                    'machine',
                    'slot.product',
                ]);
            }

            if ($lockedDispense->status !== 'DISPENSING') {
                throw ValidationException::withMessages([
                    'dispense' => [
                        "Dispense cannot be completed from status {$lockedDispense->status}.",
                    ],
                ]);
            }

            $lockedDispense->load('order.items');

            $item = $lockedDispense->order
                ->items
                ->firstWhere(
                    'slot_id',
                    $lockedDispense->slot_id
                );

            if (! $item) {
                throw ValidationException::withMessages([
                    'dispense' => [
                        'Order item for this slot was not found.',
                    ],
                ]);
            }

            $slot = MachineSlot::query()
                ->whereKey($lockedDispense->slot_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($slot->hold_qty < $item->quantity) {
                throw ValidationException::withMessages([
                    'stock' => [
                        'Insufficient reserved stock while completing dispense.',
                    ],
                ]);
            }
            $this->batchInventoryService->reserveForOrderItem(
                $item,
                $slot
            );

            /*
             * Physical stock leaves the machine here.
             */
            $slot->decrement(
                'current_qty',
                $item->quantity
            );

            /*
             * Reservation is consumed here.
             */
            $slot->decrement(
                'hold_qty',
                $item->quantity
            );

            $this->batchInventoryService->consumeForOrderItem(
                $item
            );

            $lockedDispense->update([
                'status' => 'COMPLETED',
                'completed_at' => now(),
            ]);

            $lockedDispense->order()->update([
                'status' => 'COMPLETED',
            ]);

            return $lockedDispense->fresh([
                'order',
                'machine',
                'slot.product',
            ]);
        });
    }

    public function failDispense(
        Dispense $dispense
    ): Dispense {
        return DB::transaction(function () use ($dispense) {
            $lockedDispense = Dispense::query()
                ->whereKey($dispense->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDispense->status === 'FAILED') {
                return $lockedDispense->fresh([
                    'order',
                    'machine',
                    'slot.product',
                ]);
            }

            if (
                ! in_array(
                    $lockedDispense->status,
                    ['PENDING', 'DISPENSING'],
                    true
                )
            ) {
                throw ValidationException::withMessages([
                    'dispense' => [
                        "Dispense cannot be failed from status {$lockedDispense->status}.",
                    ],
                ]);
            }

            $lockedDispense->load('order.items');

            $item = $lockedDispense->order
                ->items
                ->firstWhere(
                    'slot_id',
                    $lockedDispense->slot_id
                );

            if ($item) {
                $slot = MachineSlot::query()
                    ->whereKey($lockedDispense->slot_id)
                    ->lockForUpdate()
                    ->first();

                if ($slot) {
                    /*
                     * Product was not dispensed.
                     * Release the reservation only.
                     */
                    $releaseQty = min(
                        $slot->hold_qty,
                        $item->quantity
                    );
                    $this->batchInventoryService->releaseForOrderItem(
                        $item
                    );

                    if ($releaseQty > 0) {
                        $slot->decrement(
                            'hold_qty',
                            $releaseQty
                        );
                    }
                }
            }

            $lockedDispense->update([
                'status' => 'FAILED',
            ]);

            $lockedDispense->order()->update([
                'status' => 'FAILED',
            ]);

            return $lockedDispense->fresh([
                'order',
                'machine',
                'slot.product',
            ]);
        });
    }

    public function advanceSimulatorDispensesForOrder(Order $order): void
    {
        if (
            ! (bool) config('vending.simulator_auto_dispense', true)
            || ! $order->machine?->isAlwaysOnlineSimulator()
        ) {
            return;
        }

        $delaySeconds = max(0, (int) config('vending.simulator_dispense_delay_seconds', 2));

        $pendingDispenses = Dispense::query()
            ->where('order_id', $order->id)
            ->where('status', 'DISPENSING')
            ->where('started_at', '<=', now()->subSeconds($delaySeconds))
            ->get();

        foreach ($pendingDispenses as $dispense) {
            $this->completeDispense($dispense);

            Telemetry::create([
                'machine_id' => $dispense->machine_id,
                'temperature' => $order->machine->simulatorSafeTemperature(),
                'state' => 'IDLE',
                'door_status' => 'CLOSED',
                'created_at' => now(),
            ]);
        }
    }

    public function advancePendingSimulatorDispenses(): int
    {
        $simulatorCode = Machine::configuredSimulatorCode();

        if (
            ! (bool) config('vending.simulator_auto_dispense', true)
            || $simulatorCode === null
        ) {
            return 0;
        }

        $delaySeconds = max(0, (int) config('vending.simulator_dispense_delay_seconds', 2));

        $pendingDispenses = Dispense::query()
            ->with('machine')
            ->where('status', 'DISPENSING')
            ->where('started_at', '<=', now()->subSeconds($delaySeconds))
            ->whereHas('machine', function ($query) use ($simulatorCode): void {
                $query->whereRaw('LOWER(machine_code) = ?', [strtolower($simulatorCode)]);
            })
            ->get();

        $completedCount = 0;

        foreach ($pendingDispenses as $dispense) {
            $this->completeDispense($dispense);

            Telemetry::create([
                'machine_id' => $dispense->machine_id,
                'temperature' => $dispense->machine->simulatorSafeTemperature(),
                'state' => 'IDLE',
                'door_status' => 'CLOSED',
                'created_at' => now(),
            ]);

            $completedCount++;
        }

        return $completedCount;
    }
}
