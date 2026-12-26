<?php

namespace Tests\Feature;

use App\Models\Dispense;
use App\Models\Machine;
use App\Models\MachineSlot;
use App\Models\MachineSlotBatch;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\DispenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SlotBatchSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (empty(config('app.key'))) {
            config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);
        }
    }

    private function createMachine(string $status = 'ONLINE'): Machine
    {
        return Machine::create([
            'machine_code' => fake()->unique()->bothify('VM-###'),
            'name' => 'Vending Test',
            'status' => $status,
            'last_seen_at' => $status === 'ONLINE' ? now() : null,
            'temperature_threshold' => 80,
        ]);
    }

    private function createProduct(string $name = 'Ayam Goreng'): Product
    {
        $category = ProductCategory::firstOrCreate(['name' => 'Makanan Berat']);

        $id = DB::table('products')->insertGetId([
            'category_id' => $category->id,
            'name' => $name,
            'description' => 'Porsi 1 potong',
            'price' => 11050,
            'is_active' => DB::raw('TRUE'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Product::findOrFail($id);
    }

    public function test_creating_slot_via_web_creates_batch_and_allows_customer_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $machine = $this->createMachine();
        $product = $this->createProduct();

        $this->actingAs($admin)
            ->post("/stock-slots/machines/{$machine->id}", [
                'product_id' => $product->id,
                'capacity' => 10,
                'current_qty' => 2,
            ])
            ->assertRedirect("/stock-slots/machines/{$machine->id}");

        $slot = MachineSlot::where('machine_id', $machine->id)->firstOrFail();

        $this->assertDatabaseHas('machine_slot_batches', [
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 2,
            'quantity_remaining' => 2,
            'quantity_reserved' => 0,
            'restock_status' => 'OPENING_BALANCE',
        ]);

        $this->postJson('/order', [
            'machine_id' => $machine->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $slot->id,
                    'quantity' => 1,
                ],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'PENDING');

        $this->assertDatabaseHas('machine_slot_batches', [
            'slot_id' => $slot->id,
            'quantity_remaining' => 2,
            'quantity_reserved' => 1,
        ]);
    }

    public function test_updating_slot_stock_via_web_syncs_batch_stock(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $machine = $this->createMachine();
        $product = $this->createProduct();

        $slot = $machine->slots()->create([
            'product_id' => $product->id,
            'slot_code' => 'A01',
            'capacity' => 10,
            'current_qty' => 2,
            'hold_qty' => 0,
        ]);

        $this->actingAs($admin)
            ->put("/stock-slots/{$slot->id}", [
                'machine_id' => $machine->id,
                'product_id' => $product->id,
                'slot_code' => 'A01',
                'capacity' => 10,
                'current_qty' => 4,
            ])
            ->assertRedirect("/stock-slots/machines/{$machine->id}");

        $this->assertSame(
            4,
            (int) MachineSlotBatch::where('slot_id', $slot->id)->sum('quantity_remaining')
        );

        // Reducing current_qty reduces unreserved batch stock as well.
        $this->actingAs($admin)
            ->put("/stock-slots/{$slot->id}", [
                'machine_id' => $machine->id,
                'product_id' => $product->id,
                'slot_code' => 'A01',
                'capacity' => 10,
                'current_qty' => 1,
            ])
            ->assertRedirect("/stock-slots/machines/{$machine->id}");

        $this->assertSame(
            1,
            (int) MachineSlotBatch::where('slot_id', $slot->id)->sum('quantity_remaining')
        );
    }

    public function test_sync_slot_batches_command_backfills_legacy_slots_without_batches(): void
    {
        $machine = $this->createMachine();
        $product = $this->createProduct();

        $slot = $machine->slots()->create([
            'product_id' => $product->id,
            'slot_code' => 'A02',
            'capacity' => 5,
            'current_qty' => 1,
            'hold_qty' => 0,
        ]);

        $this->assertDatabaseCount('machine_slot_batches', 0);

        $this->artisan('vending:sync-slot-batches')
            ->assertSuccessful();

        $this->assertDatabaseHas('machine_slot_batches', [
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 1,
            'quantity_remaining' => 1,
            'quantity_reserved' => 0,
            'restock_status' => 'OPENING_BALANCE',
        ]);

        // Re-running should be idempotent.
        $this->artisan('vending:sync-slot-batches')
            ->assertSuccessful();

        $this->assertDatabaseCount('machine_slot_batches', 1);
    }

    public function test_complete_and_fail_dispense_update_batch_inventory_exactly_once(): void
    {
        $machine = $this->createMachine();
        $product = $this->createProduct();
        $service = app(DispenseService::class);

        $slot = $machine->slots()->create([
            'product_id' => $product->id,
            'slot_code' => 'A01',
            'capacity' => 10,
            'current_qty' => 5,
            'hold_qty' => 2,
        ]);

        $batch = MachineSlotBatch::create([
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 5,
            'quantity_remaining' => 5,
            'quantity_reserved' => 2,
            'filled_at' => now(),
            'expires_at' => now()->addHours(4),
            'restock_status' => 'COMPLETED',
        ]);

        // Dispense 1: COMPLETE
        $orderDone = Order::create([
            'order_code' => 'ORD-BATCH-DONE',
            'machine_id' => $machine->id,
            'status' => 'DISPENSING',
            'total_amount' => 11050,
        ]);
        $itemDone = $orderDone->items()->create([
            'product_id' => $product->id,
            'slot_id' => $slot->id,
            'quantity' => 1,
            'price' => 11050,
            'subtotal' => 11050,
        ]);
        $itemDone->batchAllocations()->create([
            'batch_id' => $batch->id,
            'quantity' => 1,
        ]);
        $dispenseDone = Dispense::create([
            'order_id' => $orderDone->id,
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'status' => 'DISPENSING',
            'started_at' => now(),
        ]);

        $service->completeDispense($dispenseDone);

        $this->assertDatabaseHas('machine_slots', [
            'id' => $slot->id,
            'current_qty' => 4,
            'hold_qty' => 1,
        ]);
        $this->assertDatabaseHas('machine_slot_batches', [
            'id' => $batch->id,
            'quantity_remaining' => 4,
            'quantity_reserved' => 1,
        ]);

        // Dispense 2: FAIL (must release reservation without consuming remaining stock)
        $orderFail = Order::create([
            'order_code' => 'ORD-BATCH-FAIL',
            'machine_id' => $machine->id,
            'status' => 'DISPENSING',
            'total_amount' => 11050,
        ]);
        $itemFail = $orderFail->items()->create([
            'product_id' => $product->id,
            'slot_id' => $slot->id,
            'quantity' => 1,
            'price' => 11050,
            'subtotal' => 11050,
        ]);
        $itemFail->batchAllocations()->create([
            'batch_id' => $batch->id,
            'quantity' => 1,
        ]);
        $dispenseFail = Dispense::create([
            'order_id' => $orderFail->id,
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'status' => 'DISPENSING',
            'started_at' => now(),
        ]);

        $service->failDispense($dispenseFail);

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
        $this->assertDatabaseHas('orders', [
            'id' => $orderFail->id,
            'status' => 'FAILED',
        ]);
    }

    public function test_customer_order_catalog_marks_expired_batch_as_unavailable_and_rejects_order_with_clear_message(): void
    {
        $machine = $this->createMachine();
        $product = $this->createProduct();

        $slot = $machine->slots()->create([
            'product_id' => $product->id,
            'slot_code' => 'A03',
            'capacity' => 5,
            'current_qty' => 1,
            'hold_qty' => 0,
        ]);

        MachineSlotBatch::create([
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 1,
            'quantity_remaining' => 1,
            'quantity_reserved' => 0,
            'filled_at' => now()->subDays(2),
            'shelf_life_minutes' => 1440,
            'expires_at' => now()->subDay(),
            'restock_status' => 'OPENING_BALANCE',
        ]);

        $this->getJson("/order/catalog?machine_id={$machine->id}")
            ->assertOk()
            ->assertJsonPath('data.slots.0.available_qty', 0)
            ->assertJsonPath('data.slots.0.physical_available_qty', 1)
            ->assertJsonPath('data.slots.0.expired_qty', 1)
            ->assertJsonPath('data.slots.0.is_expired', true);

        $this->postJson('/order', [
            'machine_id' => $machine->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $slot->id,
                    'quantity' => 1,
                ],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('batch');
    }

    public function test_operator_can_refresh_expired_slot_batch_via_web_restock_and_then_customer_can_order(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $machine = $this->createMachine();
        $product = $this->createProduct();

        $slot = $machine->slots()->create([
            'product_id' => $product->id,
            'slot_code' => 'A01',
            'capacity' => 5,
            'current_qty' => 1,
            'hold_qty' => 0,
        ]);

        $oldBatch = MachineSlotBatch::create([
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 1,
            'quantity_remaining' => 1,
            'quantity_reserved' => 0,
            'filled_at' => now()->subDays(2),
            'shelf_life_minutes' => 1440,
            'expires_at' => now()->subHour(),
            'restock_status' => 'OPENING_BALANCE',
        ]);

        $this->actingAs($operator)
            ->get("/stock-slots/machines/{$machine->id}")
            ->assertOk()
            ->assertSee('Kedaluwarsa')
            ->assertSee('Segarkan');

        $this->actingAs($operator)
            ->post("/stock-slots/{$slot->id}/restock", [
                'mode' => 'replace',
                'quantity' => 2,
                'shelf_life_minutes' => 1440,
            ])
            ->assertRedirect("/stock-slots/machines/{$machine->id}");

        $this->assertDatabaseHas('machine_slot_batches', [
            'id' => $oldBatch->id,
            'quantity_remaining' => 0,
        ]);

        $this->assertDatabaseHas('machine_slots', [
            'id' => $slot->id,
            'current_qty' => 2,
        ]);

        $this->getJson("/order/catalog?machine_id={$machine->id}")
            ->assertOk()
            ->assertJsonPath('data.slots.0.available_qty', 2)
            ->assertJsonPath('data.slots.0.is_expired', false);

        $this->postJson('/order', [
            'machine_id' => $machine->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $slot->id,
                    'quantity' => 1,
                ],
            ],
        ])->assertCreated();
    }

    public function test_sync_slot_batches_command_with_refresh_expired_replaces_expired_batches(): void
    {
        $machine = $this->createMachine();
        $product = $this->createProduct();

        $slot = $machine->slots()->create([
            'product_id' => $product->id,
            'slot_code' => 'A02',
            'capacity' => 5,
            'current_qty' => 1,
            'hold_qty' => 0,
        ]);

        $expiredBatch = MachineSlotBatch::create([
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 1,
            'quantity_remaining' => 1,
            'quantity_reserved' => 0,
            'filled_at' => now()->subDays(2),
            'shelf_life_minutes' => 1440,
            'expires_at' => now()->subHours(2),
            'restock_status' => 'OPENING_BALANCE',
        ]);

        $this->artisan('vending:sync-slot-batches --refresh-expired')
            ->assertSuccessful();

        $this->assertDatabaseHas('machine_slot_batches', [
            'id' => $expiredBatch->id,
            'quantity_remaining' => 0,
        ]);

        $this->getJson("/order/catalog?machine_id={$machine->id}")
            ->assertOk()
            ->assertJsonPath('data.slots.0.available_qty', 1)
            ->assertJsonPath('data.slots.0.is_expired', false);
    }

    public function test_pages_render_timestamps_in_asia_jakarta_wib_timezone(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $fixedUtc = \Illuminate\Support\Carbon::create(2026, 12, 26, 10, 0, 0, 'UTC');

        $machine = Machine::create([
            'machine_code' => 'VM-WIB',
            'name' => 'Mesin WIB',
            'status' => 'ONLINE',
            'last_seen_at' => $fixedUtc,
            'temperature_threshold' => 80,
        ]);

        $order = Order::create([
            'order_code' => 'ORD-WIB-001',
            'machine_id' => $machine->id,
            'status' => 'PENDING',
            'total_amount' => 11050,
        ]);
        DB::table('orders')->where('id', $order->id)->update([
            'created_at' => $fixedUtc,
            'updated_at' => $fixedUtc,
        ]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('17:00:00 WIB');

        $this->actingAs($admin)
            ->get('/orders')
            ->assertOk()
            ->assertSee('17:00:00 WIB')
            ->assertSee('26 Dec 2026');
    }
}
