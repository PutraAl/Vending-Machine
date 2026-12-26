<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\MachineSlot;
use App\Models\MachineSlotBatch;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Telemetry;
use App\Services\MqttService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

class CustomerOrderPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (empty(config('app.key'))) {
            config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);
        }
    }

    private function createMachine(
        string $status = 'ONLINE',
        float $threshold = 80.0
    ): Machine {
        return Machine::create([
            'machine_code' => fake()->unique()->bothify('VM###'),
            'name' => 'Vending Panas Lobby',
            'location' => 'Lantai 1',
            'status' => $status,
            'last_seen_at' => $status === 'ONLINE' ? now() : null,
            'temperature_threshold' => $threshold,
        ]);
    }

    private function createProduct(
        string $name = 'Nasi Goreng Panas',
        float $price = 15000,
        bool $isActive = true,
        string $categoryName = 'Makanan'
    ): Product {
        $category = ProductCategory::firstOrCreate([
            'name' => $categoryName,
        ]);

        $id = DB::table('products')->insertGetId([
            'category_id' => $category->id,
            'name' => $name,
            'description' => 'Produk siap saji hangat.',
            'price' => $price,
            'is_active' => DB::raw($isActive ? 'TRUE' : 'FALSE'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Product::findOrFail($id);
    }

    private function createSlotWithBatch(
        Machine $machine,
        Product $product,
        string $slotCode = 'A01',
        int $stock = 5,
        int $holdQty = 0,
        int $capacity = 10
    ): MachineSlot {
        $slot = $machine->slots()->create([
            'product_id' => $product->id,
            'slot_code' => $slotCode,
            'current_qty' => $stock,
            'hold_qty' => $holdQty,
            'capacity' => $capacity,
        ]);

        if ($stock > 0) {
            MachineSlotBatch::create([
                'machine_id' => $machine->id,
                'slot_id' => $slot->id,
                'product_id' => $product->id,
                'quantity_added' => $stock,
                'quantity_remaining' => $stock,
                'quantity_reserved' => $holdQty,
                'filled_at' => now(),
                'shelf_life_minutes' => 360,
                'expires_at' => now()->addHours(6),
                'restock_status' => 'COMPLETED',
            ]);
        }

        return $slot;
    }

    private function createTemperatureTelemetry(
        Machine $machine,
        float $temperature,
        ?Carbon $createdAt = null
    ): Telemetry {
        return Telemetry::create([
            'machine_id' => $machine->id,
            'temperature' => $temperature,
            'state' => 'IDLE',
            'door_status' => null,
            'created_at' => $createdAt ?? now(),
        ]);
    }

    public function test_customer_order_page_is_accessible_without_login_and_root_remains_login(): void
    {
        $machine = $this->createMachine();
        $product = $this->createProduct('Mie Goreng Hot', 12000);
        $this->createSlotWithBatch($machine, $product, 'A01', 4);

        $this->get('/order')
            ->assertOk()
            ->assertSee($machine->machine_code)
            ->assertSee('Mie Goreng Hot')
            ->assertSee('A01');

        $this->get('/')
            ->assertOk()
            ->assertSee('Welcome back');
    }

    public function test_catalog_endpoint_returns_only_active_products_with_live_available_stock(): void
    {
        $machine = $this->createMachine();
        $activeProduct = $this->createProduct('Sosis Bakar', 10000, true);
        $inactiveProduct = $this->createProduct('Produk Nonaktif', 9000, false);

        $this->createSlotWithBatch($machine, $activeProduct, 'A01', 5, 2);
        $this->createSlotWithBatch($machine, $inactiveProduct, 'A02', 5, 0);

        $response = $this->getJson("/order/catalog?machine_id={$machine->id}");

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.slots')
            ->assertJsonPath('data.slots.0.slot_code', 'A01')
            ->assertJsonPath('data.slots.0.product.name', 'Sosis Bakar')
            ->assertJsonPath('data.slots.0.available_qty', 3);
    }

    public function test_customer_can_complete_full_order_simulate_payment_dispense_and_poll_status(): void
    {
        $machine = $this->createMachine('ONLINE', 80.0);
        $product = $this->createProduct('Nasi Goreng', 15000);
        $slot = $this->createSlotWithBatch($machine, $product, 'A01', 5);

        $this->mock(MqttService::class, function (MockInterface $mock) use ($machine): void {
            $mock->shouldReceive('publishDispenseCommand')
                ->once()
                ->withArgs(
                    fn (
                        int $dispenseId,
                        int $machineId,
                        string $slotCode,
                        int $quantity,
                        ?string $deviceUid = null
                    ): bool => $dispenseId > 0
                        && $machineId === (int) $machine->id
                        && $slotCode === 'A01'
                        && $quantity === 2
                        && $deviceUid === $machine->device_uid
                );
        });

        // 1. Create order
        $createResponse = $this->postJson('/order', [
            'machine_id' => $machine->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $slot->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $createResponse
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.total_amount', 30000);

        $orderCode = $createResponse->json('data.order_code');

        $this->assertDatabaseHas('machine_slots', [
            'id' => $slot->id,
            'current_qty' => 5,
            'hold_qty' => 2,
        ]);

        $this->assertDatabaseHas('machine_slot_batches', [
            'slot_id' => $slot->id,
            'quantity_remaining' => 5,
            'quantity_reserved' => 2,
        ]);

        // 2. Simulate payment
        $payResponse = $this->postJson("/order/{$orderCode}/pay-simulate", [
            'idempotency_key' => "SIM-PAY-{$orderCode}-001",
        ]);

        $payResponse
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'READY_TO_DISPENSE')
            ->assertJsonPath('data.payment.confirmed', true);

        $this->assertDatabaseCount('payments', 1);

        // 3. Start dispense (record fresh telemetry right before dispensing to avoid remote DB latency)
        $this->createTemperatureTelemetry($machine, 70.0);
        $dispenseResponse = $this->postJson("/order/{$orderCode}/dispense");

        $dispenseResponse
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'DISPENSING')
            ->assertJsonPath('data.latest_dispense.status', 'DISPENSING');

        $this->assertDatabaseCount('dispenses', 1);

        // 4. Poll status
        $this->getJson("/order/{$orderCode}/status")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.order_code', $orderCode)
            ->assertJsonPath('data.status', 'DISPENSING')
            ->assertJsonPath('data.latest_dispense.status', 'DISPENSING');
    }

    public function test_customer_cannot_start_dispense_before_payment_is_confirmed(): void
    {
        $machine = $this->createMachine();
        $product = $this->createProduct();
        $slot = $this->createSlotWithBatch($machine, $product, 'A01', 5);
        $this->createTemperatureTelemetry($machine, 70.0);

        $createResponse = $this->postJson('/order', [
            'machine_id' => $machine->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $slot->id,
                    'quantity' => 1,
                ],
            ],
        ])->assertCreated();

        $orderCode = $createResponse->json('data.order_code');

        $this->postJson("/order/{$orderCode}/dispense")
            ->assertUnprocessable();

        $this->assertDatabaseCount('dispenses', 0);
    }

    public function test_customer_order_fails_when_machine_is_offline_or_stock_is_insufficient(): void
    {
        $offlineMachine = $this->createMachine('OFFLINE');
        $product = $this->createProduct();
        $offlineSlot = $this->createSlotWithBatch($offlineMachine, $product, 'A01', 5);

        $this->postJson('/order', [
            'machine_id' => $offlineMachine->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $offlineSlot->id,
                    'quantity' => 1,
                ],
            ],
        ])->assertUnprocessable();

        $onlineMachine = $this->createMachine('ONLINE');
        $lowSlot = $this->createSlotWithBatch($onlineMachine, $product, 'A01', 2);

        $this->postJson('/order', [
            'machine_id' => $onlineMachine->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $lowSlot->id,
                    'quantity' => 3,
                ],
            ],
        ])->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('machine_slots', [
            'id' => $lowSlot->id,
            'hold_qty' => 0,
        ]);
    }

    public function test_duplicate_payment_simulation_is_rejected_once_paid(): void
    {
        $machine = $this->createMachine();
        $product = $this->createProduct();
        $slot = $this->createSlotWithBatch($machine, $product, 'A01', 5);

        $orderCode = $this->postJson('/order', [
            'machine_id' => $machine->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $slot->id,
                    'quantity' => 1,
                ],
            ],
        ])->assertCreated()->json('data.order_code');

        $this->postJson("/order/{$orderCode}/pay-simulate", [
            'idempotency_key' => "SIM-PAY-{$orderCode}-FIRST",
        ])->assertCreated();

        $this->postJson("/order/{$orderCode}/pay-simulate", [
            'idempotency_key' => "SIM-PAY-{$orderCode}-SECOND",
        ])->assertUnprocessable();

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_dispense_is_rejected_when_temperature_telemetry_is_stale_or_exceeds_threshold(): void
    {
        $machine = $this->createMachine('ONLINE', 80.0);
        $product = $this->createProduct();
        $slot = $this->createSlotWithBatch($machine, $product, 'A01', 5);

        $orderCode = $this->postJson('/order', [
            'machine_id' => $machine->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $slot->id,
                    'quantity' => 1,
                ],
            ],
        ])->assertCreated()->json('data.order_code');

        $this->postJson("/order/{$orderCode}/pay-simulate", [
            'idempotency_key' => "SIM-PAY-{$orderCode}-TEMP",
        ])->assertCreated();

        // Stale telemetry
        $this->createTemperatureTelemetry($machine, 70.0, now()->subSeconds(40));

        $this->postJson("/order/{$orderCode}/dispense")
            ->assertUnprocessable();

        // High temperature exceeding threshold
        $this->createTemperatureTelemetry($machine, 85.0, now());

        $this->postJson("/order/{$orderCode}/dispense")
            ->assertUnprocessable();

        $this->assertDatabaseHas('orders', [
            'order_code' => $orderCode,
            'status' => 'READY_TO_DISPENSE',
        ]);
    }

    public function test_dispense_handles_mqtt_failure_without_leaking_internal_error_details(): void
    {
        $machine = $this->createMachine('ONLINE', 80.0);
        $product = $this->createProduct();
        $slot = $this->createSlotWithBatch($machine, $product, 'A01', 5);
        $this->createTemperatureTelemetry($machine, 70.0);

        $orderCode = $this->postJson('/order', [
            'machine_id' => $machine->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $slot->id,
                    'quantity' => 1,
                ],
            ],
        ])->assertCreated()->json('data.order_code');

        $this->postJson("/order/{$orderCode}/pay-simulate", [
            'idempotency_key' => "SIM-PAY-{$orderCode}-MQTT-FAIL",
        ])->assertCreated();

        $this->mock(MqttService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('publishDispenseCommand')
                ->once()
                ->andThrow(new \RuntimeException('secret-broker-password'));
        });

        $response = $this->postJson("/order/{$orderCode}/dispense");

        $response
            ->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.order_code', $orderCode);

        $this->assertStringNotContainsString(
            'secret-broker-password',
            $response->getContent()
        );
    }
}
