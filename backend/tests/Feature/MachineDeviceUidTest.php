<?php

namespace Tests\Feature;

use App\Models\Dispense;
use App\Models\Machine;
use App\Models\MachineSlotBatch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Telemetry;
use App\Models\User;
use App\Services\MqttService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

class MachineDeviceUidTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (empty(config('app.key'))) {
            config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);
        }

        config(['mqtt.ingest_token' => 'test-ingest-token']);
    }

    private function createProduct(string $name = 'Nasi Goreng'): Product
    {
        $category = ProductCategory::firstOrCreate(['name' => 'Makanan']);

        $id = DB::table('products')->insertGetId([
            'category_id' => $category->id,
            'name' => $name,
            'description' => 'Produk hangat',
            'price' => 15000,
            'is_active' => DB::raw('TRUE'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Product::findOrFail($id);
    }

    public function test_machine_creation_auto_generates_unique_device_uid_and_update_preserves_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $machineA = Machine::create([
            'machine_code' => 'VM-001',
            'name' => 'Mesin Lobby',
            'status' => 'OFFLINE',
            'temperature_threshold' => 80,
        ]);

        $machineB = Machine::create([
            'machine_code' => 'VM-002',
            'name' => 'Mesin Kantin',
            'status' => 'OFFLINE',
            'temperature_threshold' => 80,
        ]);

        $this->assertStringStartsWith('DEV-', $machineA->device_uid);
        $this->assertStringStartsWith('DEV-', $machineB->device_uid);
        $this->assertNotSame($machineA->device_uid, $machineB->device_uid);

        $originalUid = $machineA->device_uid;

        $this->actingAs($admin)
            ->putJson("/api/v1/machines/{$machineA->id}", [
                'machine_code' => 'VM-001',
                'name' => 'Mesin Lobby Renovasi',
                'status' => 'ONLINE',
                'temperature_threshold' => 82,
            ])
            ->assertOk()
            ->assertJsonPath('data.device_uid', $originalUid);

        $this->assertDatabaseHas('machines', [
            'id' => $machineA->id,
            'device_uid' => $originalUid,
            'name' => 'Mesin Lobby Renovasi',
        ]);
    }

    public function test_mqtt_ingest_accepts_device_uid_without_machine_id(): void
    {
        $machine = Machine::create([
            'machine_code' => 'VM-001',
            'name' => 'Mesin A',
            'status' => 'ONLINE',
            'temperature_threshold' => 80,
        ]);

        $product = $this->createProduct();
        $slot = $machine->slots()->create([
            'product_id' => $product->id,
            'slot_code' => 'A01',
            'current_qty' => 5,
            'hold_qty' => 1,
            'capacity' => 10,
        ]);

        $batch = MachineSlotBatch::create([
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 5,
            'quantity_remaining' => 5,
            'quantity_reserved' => 1,
            'filled_at' => now(),
            'expires_at' => now()->addHours(4),
            'restock_status' => 'COMPLETED',
        ]);

        $order = Order::create([
            'order_code' => 'ORD-UID-001',
            'machine_id' => $machine->id,
            'status' => 'DISPENSING',
            'total_amount' => 15000,
        ]);

        $orderItem = $order->items()->create([
            'product_id' => $product->id,
            'slot_id' => $slot->id,
            'quantity' => 1,
            'price' => 15000,
            'subtotal' => 15000,
        ]);

        $orderItem->batchAllocations()->create([
            'batch_id' => $batch->id,
            'quantity' => 1,
        ]);

        $dispense = Dispense::create([
            'order_id' => $order->id,
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'status' => 'DISPENSING',
            'started_at' => now(),
        ]);

        // Temperature via device_uid only
        $this->withHeader('X-MQTT-INGEST-TOKEN', 'test-ingest-token')
            ->postJson('/api/v1/mqtt/ingest', [
                'topic' => 'vending/machine/temperature',
                'payload' => [
                    'device_uid' => $machine->device_uid,
                    'temperature' => 71.5,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('machine_id', $machine->id)
            ->assertJsonPath('device_uid', $machine->device_uid);

        $this->assertDatabaseHas('telemetries', [
            'machine_id' => $machine->id,
            'temperature' => 71.5,
        ]);

        // Error via device_uid only
        $this->withHeader('X-MQTT-INGEST-TOKEN', 'test-ingest-token')
            ->postJson('/api/v1/mqtt/ingest', [
                'topic' => 'vending/machine/error',
                'payload' => [
                    'device_uid' => $machine->device_uid,
                    'error' => 'DOOR_OPEN',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('device_uid', $machine->device_uid);

        $this->assertDatabaseHas('machine_errors', [
            'machine_id' => $machine->id,
            'error_code' => 'DOOR_OPEN',
        ]);

        // Status via device_uid only
        $this->withHeader('X-MQTT-INGEST-TOKEN', 'test-ingest-token')
            ->postJson('/api/v1/mqtt/ingest', [
                'topic' => 'vending/machine/status',
                'payload' => [
                    'device_uid' => $machine->device_uid,
                    'state' => 'VALIDATING',
                    'dispense_id' => $dispense->id,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('machine_id', $machine->id)
            ->assertJsonPath('device_uid', $machine->device_uid);

        $this->assertDatabaseHas('telemetries', [
            'machine_id' => $machine->id,
            'state' => 'VALIDATING',
        ]);

        // Inventory telemetry via device_uid only (must not overwrite DB stock)
        $this->withHeader('X-MQTT-INGEST-TOKEN', 'test-ingest-token')
            ->postJson('/api/v1/mqtt/ingest', [
                'topic' => 'vending/machine/inventory',
                'payload' => [
                    'device_uid' => $machine->device_uid,
                    'slot' => 'A01',
                    'current_qty' => 2,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('machine_id', $machine->id)
            ->assertJsonPath('device_uid', $machine->device_uid);

        $this->assertDatabaseHas('machine_slots', [
            'id' => $slot->id,
            'current_qty' => 5,
        ]);

        // Status DONE via device_uid only (verifies full completion with batch consume)
        $this->withHeader('X-MQTT-INGEST-TOKEN', 'test-ingest-token')
            ->postJson('/api/v1/mqtt/ingest', [
                'topic' => 'vending/machine/status',
                'payload' => [
                    'device_uid' => $machine->device_uid,
                    'state' => 'DONE',
                    'dispense_id' => $dispense->id,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('machine_id', $machine->id)
            ->assertJsonPath('device_uid', $machine->device_uid);

        $this->assertDatabaseHas('dispenses', [
            'id' => $dispense->id,
            'status' => 'COMPLETED',
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'COMPLETED',
        ]);
        $this->assertDatabaseHas('machine_slots', [
            'id' => $slot->id,
            'current_qty' => 4,
            'hold_qty' => 0,
        ]);
        $this->assertDatabaseHas('machine_slot_batches', [
            'id' => $batch->id,
            'quantity_remaining' => 4,
            'quantity_reserved' => 0,
        ]);
    }

    public function test_mqtt_ingest_remains_backward_compatible_with_legacy_machine_id(): void
    {
        $machine = Machine::create([
            'machine_code' => 'VM-001',
            'name' => 'Mesin Lama',
            'status' => 'ONLINE',
            'temperature_threshold' => 80,
        ]);

        $this->withHeader('X-MQTT-INGEST-TOKEN', 'test-ingest-token')
            ->postJson('/api/v1/mqtt/ingest', [
                'topic' => 'vending/machine/temperature',
                'payload' => [
                    'machine_id' => $machine->id,
                    'temperature' => 69.2,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('machine_id', $machine->id)
            ->assertJsonPath('device_uid', $machine->device_uid);
    }

    public function test_mqtt_ingest_rejects_mismatched_device_uid_and_machine_id(): void
    {
        $machineA = Machine::create([
            'machine_code' => 'VM-001',
            'name' => 'Mesin A',
            'status' => 'ONLINE',
            'temperature_threshold' => 80,
        ]);

        $machineB = Machine::create([
            'machine_code' => 'VM-002',
            'name' => 'Mesin B',
            'status' => 'ONLINE',
            'temperature_threshold' => 80,
        ]);

        $this->withHeader('X-MQTT-INGEST-TOKEN', 'test-ingest-token')
            ->postJson('/api/v1/mqtt/ingest', [
                'topic' => 'vending/machine/temperature',
                'payload' => [
                    'device_uid' => $machineA->device_uid,
                    'machine_id' => $machineB->id,
                    'temperature' => 70.0,
                ],
            ])
            ->assertNotFound();

        $this->withHeader('X-MQTT-INGEST-TOKEN', 'test-ingest-token')
            ->postJson('/api/v1/mqtt/ingest', [
                'topic' => 'vending/machine/temperature',
                'payload' => [
                    'device_uid' => 'DEV-UNKNOWN',
                    'machine_id' => $machineA->id,
                    'temperature' => 70.0,
                ],
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('telemetries', 0);
    }

    public function test_dispense_publishes_both_machine_id_and_device_uid(): void
    {
        $machine = Machine::create([
            'machine_code' => 'VM-001',
            'name' => 'Mesin Dispense',
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'temperature_threshold' => 80,
        ]);

        $product = $this->createProduct();
        $slot = $machine->slots()->create([
            'product_id' => $product->id,
            'slot_code' => 'A01',
            'current_qty' => 5,
            'hold_qty' => 1,
            'capacity' => 10,
        ]);

        MachineSlotBatch::create([
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 5,
            'quantity_remaining' => 5,
            'quantity_reserved' => 0,
            'filled_at' => now(),
            'expires_at' => now()->addHours(4),
            'restock_status' => 'COMPLETED',
        ]);

        $order = Order::create([
            'order_code' => 'ORD-UID-DISP',
            'machine_id' => $machine->id,
            'status' => 'READY_TO_DISPENSE',
            'total_amount' => 15000,
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'slot_id' => $slot->id,
            'quantity' => 1,
            'price' => 15000,
            'subtotal' => 15000,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'idempotency_key' => 'PAY-UID-001',
        ]);

        Telemetry::create([
            'machine_id' => $machine->id,
            'temperature' => 70.0,
            'state' => 'IDLE',
            'door_status' => null,
            'created_at' => now(),
        ]);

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
                        && $quantity === 1
                        && $deviceUid === $machine->device_uid
                );
        });

        $this->postJson("/api/v1/payments/{$payment->id}/confirm-dispense")
            ->assertCreated()
            ->assertJsonPath('data.dispense.status', 'DISPENSING');
    }

    public function test_customer_order_page_can_select_machine_by_machine_code_or_device_uid(): void
    {
        $machineA = Machine::create([
            'machine_code' => 'VM-001',
            'name' => 'Mesin Alpha',
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'temperature_threshold' => 80,
        ]);

        $machineB = Machine::create([
            'machine_code' => 'VM-002',
            'name' => 'Mesin Beta',
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'temperature_threshold' => 80,
        ]);

        $this->getJson('/order/catalog?machine=vm-002')
            ->assertOk()
            ->assertJsonPath('data.selected_machine_id', $machineB->id);

        $this->getJson("/order/catalog?device_uid={$machineB->device_uid}")
            ->assertOk()
            ->assertJsonPath('data.selected_machine_id', $machineB->id);

        $this->getJson('/order/catalog?machine=VM-001')
            ->assertOk()
            ->assertJsonPath('data.selected_machine_id', $machineA->id)
            ->assertJsonPath('data.machines.0.device_uid', $machineA->device_uid);
    }

    public function test_admin_machines_page_displays_device_uid_and_suggested_code(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $machine = Machine::create([
            'machine_code' => 'VM-005',
            'name' => 'Mesin Utama',
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'temperature_threshold' => 80,
        ]);

        $this->actingAs($admin)
            ->get('/machines')
            ->assertOk()
            ->assertSee($machine->device_uid)
            ->assertSee('VM-006')
            ->assertSee('Copy UID')
            ->assertSee('Copy .env')
            ->assertSee('Link Order');
    }
}
