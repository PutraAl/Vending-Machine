<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\MachineSlotBatch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MachinePresenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (empty(config('app.key'))) {
            config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);
        }

        config([
            'mqtt.ingest_token' => 'test-ingest-token',
            'vending.machine_offline_timeout_seconds' => 20,
        ]);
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

    public function test_new_machine_starts_offline_and_becomes_online_when_mqtt_publishes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post('/machines', [
                'machine_code' => 'VM-010',
                'name' => 'Mesin Baru',
                'status' => 'ONLINE',
                'temperature_threshold' => 80,
            ])
            ->assertRedirect('/machines');

        $machine = Machine::where('machine_code', 'VM-010')->firstOrFail();
        $this->assertSame('OFFLINE', $machine->status);
        $this->assertNull($machine->last_seen_at);

        $this->withHeader('X-MQTT-INGEST-TOKEN', 'test-ingest-token')
            ->postJson('/api/v1/mqtt/ingest', [
                'topic' => 'vending/machine/temperature',
                'payload' => [
                    'device_uid' => $machine->device_uid,
                    'temperature' => 70.5,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('machine_status', 'ONLINE');

        $machine->refresh();
        $this->assertSame('ONLINE', $machine->status);
        $this->assertNotNull($machine->last_seen_at);
    }

    public function test_machine_becomes_offline_immediately_when_mqtt_publishes_offline_status(): void
    {
        $machine = Machine::create([
            'machine_code' => 'VM-011',
            'name' => 'Mesin Aktif',
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'temperature_threshold' => 80,
        ]);

        $this->withHeader('X-MQTT-INGEST-TOKEN', 'test-ingest-token')
            ->postJson('/api/v1/mqtt/ingest', [
                'topic' => 'vending/machine/status',
                'payload' => [
                    'device_uid' => $machine->device_uid,
                    'state' => 'OFFLINE',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('machine_status', 'OFFLINE');

        $machine->refresh();
        $this->assertSame('OFFLINE', $machine->status);
        $this->assertNotNull($machine->last_seen_at);
    }

    public function test_machine_becomes_offline_automatically_when_heartbeat_expires_and_blocks_orders(): void
    {
        $machine = Machine::create([
            'machine_code' => 'VM-012',
            'name' => 'Mesin Diam',
            'status' => 'ONLINE',
            'last_seen_at' => now()->subSeconds(30),
            'temperature_threshold' => 80,
        ]);

        $product = $this->createProduct();
        $slot = $machine->slots()->create([
            'product_id' => $product->id,
            'slot_code' => 'A01',
            'current_qty' => 5,
            'hold_qty' => 0,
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

        $this->postJson('/order', [
            'machine_id' => $machine->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $slot->id,
                    'quantity' => 1,
                ],
            ],
        ])->assertUnprocessable();

        $this->assertDatabaseHas('machines', [
            'id' => $machine->id,
            'status' => 'OFFLINE',
        ]);
    }

    public function test_machine_never_seen_via_mqtt_is_synced_to_offline(): void
    {
        $machine = Machine::create([
            'machine_code' => 'VM-013',
            'name' => 'Mesin Tanpa Sinyal',
            'status' => 'ONLINE',
            'last_seen_at' => null,
            'temperature_threshold' => 80,
        ]);

        $this->getJson("/order/catalog?machine_id={$machine->id}")
            ->assertOk()
            ->assertJsonPath('data.machines.0.status', 'OFFLINE');

        $this->assertDatabaseHas('machines', [
            'id' => $machine->id,
            'status' => 'OFFLINE',
        ]);
    }

    public function test_sync_machine_status_command_marks_only_stale_machines_offline(): void
    {
        $stale = Machine::create([
            'machine_code' => 'VM-014',
            'name' => 'Mesin Basi',
            'status' => 'ONLINE',
            'last_seen_at' => now()->subSeconds(45),
            'temperature_threshold' => 80,
        ]);

        $fresh = Machine::create([
            'machine_code' => 'VM-015',
            'name' => 'Mesin Segar',
            'status' => 'ONLINE',
            'last_seen_at' => now()->subSeconds(5),
            'temperature_threshold' => 80,
        ]);

        $this->artisan('vending:sync-machine-status')
            ->assertSuccessful();

        $this->assertDatabaseHas('machines', [
            'id' => $stale->id,
            'status' => 'OFFLINE',
        ]);

        $this->assertDatabaseHas('machines', [
            'id' => $fresh->id,
            'status' => 'ONLINE',
        ]);
    }

    public function test_dashboard_reflects_synced_online_and_offline_machine_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $online = Machine::create([
            'machine_code' => 'VM-020',
            'name' => 'Mesin Hidup',
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'temperature_threshold' => 80,
        ]);

        $stale = Machine::create([
            'machine_code' => 'VM-021',
            'name' => 'Mesin Mati',
            'status' => 'ONLINE',
            'last_seen_at' => now()->subSeconds(60),
            'temperature_threshold' => 80,
        ]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('1 online · 1 offline')
            ->assertSee('VM-020')
            ->assertSee('VM-021')
            ->assertSee('ONLINE')
            ->assertSee('OFFLINE')
            ->assertSee('Last Seen');

        $this->assertDatabaseHas('machines', [
            'id' => $online->id,
            'status' => 'ONLINE',
        ]);
        $this->assertDatabaseHas('machines', [
            'id' => $stale->id,
            'status' => 'OFFLINE',
        ]);
    }
}
