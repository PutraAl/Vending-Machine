<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateOrderRequest;
use App\Models\Machine;
use App\Models\MachineSlot;
use App\Models\Order;
use App\Services\DispenseService;
use App\Services\MachinePresenceService;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerOrderController extends Controller
{
    private const ORDER_RELATIONS = [
        'machine.latestTemperatureTelemetry',
        'items.product',
        'items.slot',
        'payment',
        'dispenses',
    ];

    public function __construct(
        private readonly OrderService $orderService,
        private readonly DispenseService $dispenseService,
        private readonly MachinePresenceService $machinePresenceService
    ) {
    }

    public function index(Request $request): View
    {
        $catalog = $this->buildCatalogPayload(
            $request->filled('machine_id') ? $request->integer('machine_id') : null,
            $this->extractMachineRef($request)
        );

        return view('customer.order', [
            'initialCatalog' => $catalog,
        ]);
    }

    public function catalog(Request $request): JsonResponse
    {
        $catalog = $this->buildCatalogPayload(
            $request->filled('machine_id') ? $request->integer('machine_id') : null,
            $this->extractMachineRef($request)
        );

        return response()->json([
            'success' => true,
            'data' => $catalog,
        ]);
    }

    private function extractMachineRef(Request $request): ?string
    {
        $ref = trim((string) ($request->query('device_uid', '') ?: $request->query('machine', '')));

        return $ref !== '' ? $ref : null;
    }

    public function store(CreateOrderRequest $request): JsonResponse
    {
        $order = $this->orderService->createOrder(
            $request->integer('machine_id'),
            $request->validated('items')
        );

        $order->load(self::ORDER_RELATIONS);

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil dibuat. Silakan lanjutkan pembayaran.',
            'data' => $this->formatOrderPayload($order),
        ], 201);
    }

    public function simulatePayment(Request $request, string $orderCode): JsonResponse
    {
        $validated = $request->validate([
            'idempotency_key' => [
                'required',
                'string',
                'max:255',
            ],
        ]);

        $order = $this->orderService->confirmPayment(
            $orderCode,
            $validated['idempotency_key']
        );

        $order->load(self::ORDER_RELATIONS);

        return response()->json([
            'success' => true,
            'message' => 'Pembayaran simulasi berhasil dikonfirmasi.',
            'data' => $this->formatOrderPayload($order),
        ], 201);
    }

    public function startDispense(string $orderCode): JsonResponse
    {
        $order = Order::query()
            ->with(self::ORDER_RELATIONS)
            ->where('order_code', $orderCode)
            ->first();

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak ditemukan.',
            ], 404);
        }

        if ($order->payment === null || $order->status !== 'READY_TO_DISPENSE') {
            throw ValidationException::withMessages([
                'order' => [
                    "Pesanan belum dapat di-dispense karena status saat ini adalah {$order->status} atau pembayaran belum terkonfirmasi.",
                ],
            ]);
        }

        try {
            $this->dispenseService->startDispense($order);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);

            $order = $order->fresh(self::ORDER_RELATIONS) ?? $order;

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim perintah dispense ke mesin. Periksa koneksi mesin/MQTT atau hubungi operator.',
                'data' => $this->formatOrderPayload($order),
            ], 502);
        }

        $order = $order->fresh(self::ORDER_RELATIONS) ?? $order;

        return response()->json([
            'success' => true,
            'message' => 'Perintah dispense berhasil dikirim ke mesin.',
            'data' => $this->formatOrderPayload($order),
        ], 201);
    }

    public function status(string $orderCode): JsonResponse
    {
        $order = Order::query()
            ->with(self::ORDER_RELATIONS)
            ->where('order_code', $orderCode)
            ->first();

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak ditemukan.',
            ], 404);
        }

        $this->dispenseService->advanceSimulatorDispensesForOrder($order);
        $order = $order->fresh(self::ORDER_RELATIONS) ?? $order;

        return response()->json([
            'success' => true,
            'data' => $this->formatOrderPayload($order),
        ]);
    }

    private function buildCatalogPayload(
        ?int $requestedMachineId = null,
        ?string $requestedMachineRef = null
    ): array {
        $this->machinePresenceService->syncStaleMachines();

        $machines = Machine::query()
            ->with('latestTemperatureTelemetry')
            ->orderBy('machine_code')
            ->get();

        $selectedMachine = null;

        if ($requestedMachineId !== null) {
            $selectedMachine = $machines->firstWhere('id', $requestedMachineId);
        }

        if (! $selectedMachine && $requestedMachineRef !== null) {
            $selectedMachine = $machines->first(
                fn (Machine $machine): bool => strcasecmp((string) $machine->device_uid, $requestedMachineRef) === 0
                    || strcasecmp((string) $machine->machine_code, $requestedMachineRef) === 0
            );
        }

        if (! $selectedMachine) {
            $selectedMachine = $machines->firstWhere('status', 'ONLINE') ?? $machines->first();
        }

        $slots = collect();

        if ($selectedMachine) {
            $now = now();

            $slots = MachineSlot::query()
                ->with([
                    'product.category',
                    'batches' => function ($query) {
                        $query->whereIn('restock_status', ['COMPLETED', 'OPENING_BALANCE'])
                            ->where('quantity_remaining', '>', 0);
                    },
                ])
                ->where('machine_id', $selectedMachine->id)
                ->whereHas('product', function ($query) {
                    $query->whereRaw('"products"."is_active" IS TRUE');
                })
                ->orderBy('slot_code')
                ->get()
                ->map(function (MachineSlot $slot) use ($now): array {
                    $slotAvailable = $slot->availableQuantity();

                    $productBatches = $slot->batches->filter(
                        fn ($batch): bool => (int) $batch->product_id === (int) $slot->product_id
                    );

                    $freshBatchAvailable = (int) $productBatches
                        ->filter(fn ($batch): bool => $batch->expires_at === null || $batch->expires_at->gt($now))
                        ->sum(fn ($batch): int => max(0, (int) $batch->quantity_remaining - (int) $batch->quantity_reserved));

                    $expiredQty = (int) $productBatches
                        ->filter(fn ($batch): bool => $batch->expires_at !== null && $batch->expires_at->lte($now))
                        ->sum(fn ($batch): int => (int) $batch->quantity_remaining);

                    $sellableQty = min($slotAvailable, $freshBatchAvailable);
                    $isExpired = $slotAvailable > 0 && $sellableQty === 0 && $expiredQty > 0;

                    return [
                        'slot_id' => $slot->id,
                        'slot_code' => $slot->slot_code,
                        'capacity' => $slot->capacity,
                        'current_qty' => $slot->current_qty,
                        'hold_qty' => $slot->hold_qty,
                        'available_qty' => $sellableQty,
                        'physical_available_qty' => $slotAvailable,
                        'expired_qty' => $expiredQty,
                        'is_expired' => $isExpired,
                        'product' => [
                            'id' => $slot->product->id,
                            'name' => $slot->product->name,
                            'description' => $slot->product->description,
                            'price' => (float) $slot->product->price,
                            'image' => $slot->product->image,
                            'category_id' => $slot->product->category_id,
                            'category_name' => $slot->product->category?->name ?? 'Lainnya',
                        ],
                    ];
                })
                ->values();
        }

        $categories = $slots
            ->map(fn (array $slot): array => [
                'id' => $slot['product']['category_id'],
                'name' => $slot['product']['category_name'],
            ])
            ->unique('id')
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return [
            'machines' => $machines
                ->map(fn (Machine $machine): array => $this->formatMachinePayload($machine))
                ->values()
                ->all(),
            'selected_machine_id' => $selectedMachine?->id,
            'slots' => $slots->all(),
            'categories' => $categories->all(),
        ];
    }

    private function formatMachinePayload(Machine $machine): array
    {
        $telemetry = $machine->latestTemperatureTelemetry;
        $temperature = $telemetry?->temperature !== null
            ? (float) $telemetry->temperature
            : null;
        $recordedAt = $telemetry?->created_at;
        $staleSeconds = $this->machinePresenceService->temperatureStaleSeconds();
        $isTemperatureFresh = $recordedAt !== null
            && $recordedAt->greaterThanOrEqualTo(now()->subSeconds($staleSeconds));
        $isSimulator = $machine->isAlwaysOnlineSimulator();
        $threshold = (float) $machine->temperature_threshold;

        if ($isSimulator && (! $isTemperatureFresh || $temperature === null)) {
            $temperature = $machine->simulatorSafeTemperature();
            $recordedAt = now();
            $isTemperatureFresh = true;
        }

        $isTemperatureSafe = $isTemperatureFresh
            && $temperature !== null
            && is_finite($temperature)
            && $temperature <= $threshold;

        return [
            'id' => $machine->id,
            'machine_code' => $machine->machine_code,
            'device_uid' => $machine->device_uid,
            'name' => $machine->name,
            'location' => $machine->location,
            'status' => $machine->status,
            'is_simulator' => $isSimulator,
            'last_seen_at' => $machine->last_seen_at?->toIso8601String(),
            'temperature_threshold' => $threshold,
            'temperature' => $temperature,
            'temperature_recorded_at' => $recordedAt?->toIso8601String(),
            'temperature_stale_seconds' => $staleSeconds,
            'is_temperature_fresh' => $isTemperatureFresh,
            'is_temperature_safe' => $isTemperatureSafe,
        ];
    }

    private function formatOrderPayload(Order $order): array
    {
        $latestDispense = $order->dispenses
            ->sortByDesc('id')
            ->first();

        return [
            'id' => $order->id,
            'order_code' => $order->order_code,
            'status' => $order->status,
            'total_amount' => (float) $order->total_amount,
            'created_at' => $order->created_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
            'machine' => $order->machine
                ? $this->formatMachinePayload($order->machine)
                : null,
            'items' => $order->items
                ->map(fn ($item): array => [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product?->name ?? 'Produk tidak ditemukan',
                    'product_image' => $item->product?->image,
                    'slot_id' => $item->slot_id,
                    'slot_code' => $item->slot?->slot_code ?? '-',
                    'quantity' => (int) $item->quantity,
                    'price' => (float) $item->price,
                    'subtotal' => (float) $item->subtotal,
                ])
                ->values()
                ->all(),
            'payment' => $order->payment
                ? [
                    'id' => $order->payment->id,
                    'confirmed' => true,
                    'paid_at' => $order->payment->created_at?->toIso8601String(),
                ]
                : null,
            'latest_dispense' => $latestDispense
                ? [
                    'id' => $latestDispense->id,
                    'status' => $latestDispense->status,
                    'started_at' => $latestDispense->started_at?->toIso8601String(),
                    'completed_at' => $latestDispense->completed_at?->toIso8601String(),
                ]
                : null,
        ];
    }
}
