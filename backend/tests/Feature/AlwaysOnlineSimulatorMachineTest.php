<?php

namespace Tests\Feature;

use App\Models\Dispense;
use App\Models\Machine;
use App\Models\MachineSlotBatch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\MachinePresenceService;
use App\Services\MqttService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

class AlwaysOnlineSimulatorMachineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (empty(config('app.key'))) {
            config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);
        }

        config([
            'vending.machine_offline_timeout_seconds' => 20,
            'vending.temperature_stale_seconds' => 30,
            'vending.simulator_machine_code' => 'simulator',
            'vending.simulator_default_temperature' => 68.0,
            'vending.simulator_auto_dispense' => true,
            'vending.simulator_dispense_delay_seconds' => 2,
        ]);
    }

    private function createProduct(string $name = 'Nasi Goreng Panas'): Product
    {
        $category = ProductCategory::firstOrCreate(['name' => 'Makanan Berat']);

        $id = DB::table('products')->insertGetId([
            'category_id' => $category->id,
            'name' => $name,
            'description' => 'Produk siap saji hangat.',
            'price' => 15000,
            'is_active' => DB::raw('TRUE'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Product::findOrFail($id);
    }

    public function test_only_configured_simulator_machine_stays_online_while_normal_machines_go_offline(): void
    {
        $simulator = Machine::create([
            'machine_code' => 'simulator',
            'name' => 'Vending-Simulator-1',
            'location' => 'Virtual',
            'status' => 'OFFLINE',
            'last_seen_at' => null,
            'temperature_threshold' => 100,
        ]);

        $fakeNameMachine = Machine::create([
            'machine_code' => 'VM-001',
            'name' => 'Simulator Palsu',
            'location' => 'Lab',
            'status' => 'ONLINE',
            'last_seen_at' => now()->subSeconds(60),
            'temperature_threshold' => 80,
        ]);

        $normalMachine = Machine::create([
            'machine_code' => 'VM-002',
            'name' => 'Mesin Normal',
            'location' => 'Lobby',
            'status' => 'ONLINE',
            'last_seen_at' => now()->subSeconds(60),
            'temperature_threshold' => 80,
        ]);

        $this->artisan('vending:sync-machine-status')->assertSuccessful();

        $presence = app(MachinePresenceService::class);
        $presence->markOffline($simulator);

        $response = $this->getJson('/order/catalog');
        $response->assertOk();

        $machines = collect($response->json('data.machines'))->keyBy('machine_code');

        $this->assertSame('ONLINE', $simulator->fresh()->status);
        $this->assertNotNull($simulator->fresh()->last_seen_at);
        $this->assertSame('ONLINE', $machines['simulator']['status']);
        $this->assertTrue($machines['simulator']['is_simulator']);
        $this->assertTrue($machines['simulator']['is_temperature_safe']);
        $this->assertEquals(68.0, $machines['simulator']['temperature']);

        $this->assertSame('OFFLINE', $fakeNameMachine->fresh()->status);
        $this->assertSame('OFFLINE', $machines['VM-001']['status']);
        $this->assertFalse($machines['VM-001']['is_simulator']);

        $this->assertSame('OFFLINE', $normalMachine->fresh()->status);
        $this->assertSame('OFFLINE', $machines['VM-002']['status']);
        $this->assertFalse($machines['VM-002']['is_simulator']);

        // Dashboard menampilkan badge SIMULATOR hanya untuk mesin simulator
        $admin = User::factory()->create(['role' => 'admin']);
        $dashboard = $this->actingAs($admin)->get('/dashboard');
        $dashboard->assertOk()
            ->assertSee('1 online · 2 offline')
            ->assertSee('Always online (simulator)');
        $this->assertSame(1, substr_count($dashboard->getContent(), 'Always online (simulator)'));
    }

    public function test_simulator_machine_completes_full_order_and_auto_dispense_without_mqtt_or_prior_telemetry(): void
    {
        // Pakai jeda panjang di test agar tidak terpengaruh latensi jaringan DB remote saat poll langsung.
        config(['vending.simulator_dispense_delay_seconds' => 60]);

        $simulator = Machine::create([
            'machine_code' => 'simulator',
            'name' => 'Vending-Simulator-1',
            'location' => 'Virtual',
            'status' => 'OFFLINE',
            'last_seen_at' => null,
            'temperature_threshold' => 100,
        ]);

        $product = $this->createProduct();
        $slot = $simulator->slots()->create([
            'product_id' => $product->id,
            'slot_code' => 'A01',
            'current_qty' => 5,
            'hold_qty' => 0,
            'capacity' => 10,
        ]);

        MachineSlotBatch::create([
            'machine_id' => $simulator->id,
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 5,
            'quantity_remaining' => 5,
            'quantity_reserved' => 0,
            'filled_at' => now(),
            'shelf_life_minutes' => 360,
            'expires_at' => now()->addHours(6),
            'restock_status' => 'COMPLETED',
        ]);

        $this->mock(MqttService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('publishDispenseCommand');
        });

        // 1. Order berhasil dibuat meskipun mesin sebelumnya OFFLINE tanpa telemetry
        $orderResponse = $this->postJson('/order', [
            'machine_id' => $simulator->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'slot_id' => $slot->id,
                    'quantity' => 2,
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'PENDING');

        $orderCode = $orderResponse->json('data.order_code');

        $this->assertDatabaseHas('machine_slots', [
            'id' => $slot->id,
            'current_qty' => 5,
            'hold_qty' => 2,
        ]);

        // 2. Pembayaran simulasi
        $this->postJson("/order/{$orderCode}/pay-simulate", [
            'idempotency_key' => "SIM-PAY-{$orderCode}-001",
        ])->assertCreated()
            ->assertJsonPath('data.status', 'READY_TO_DISPENSE');

        // 3. Mulai dispense tanpa MQTT & tanpa telemetry suhu awal
        $this->postJson("/order/{$orderCode}/dispense")
            ->assertCreated()
            ->assertJsonPath('data.status', 'DISPENSING')
            ->assertJsonPath('data.latest_dispense.status', 'DISPENSING');

        // 4. Poll langsung sebelum jeda 60 detik -> masih DISPENSING
        $this->getJson("/order/{$orderCode}/status")
            ->assertOk()
            ->assertJsonPath('data.status', 'DISPENSING');

        // 5. Majukan waktu started_at melewati jeda -> otomatis COMPLETED
        $dispense = Dispense::firstOrFail();
        $dispense->update(['started_at' => now()->subSeconds(65)]);

        $this->getJson("/order/{$orderCode}/status")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.latest_dispense.status', 'COMPLETED');

        // 6. Poll kedua (idempotensi) -> stok tetap berkurang tepat satu kali
        $this->getJson("/order/{$orderCode}/status")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED');

        $this->assertDatabaseHas('machine_slots', [
            'id' => $slot->id,
            'current_qty' => 3,
            'hold_qty' => 0,
        ]);

        $this->assertDatabaseHas('machine_slot_batches', [
            'slot_id' => $slot->id,
            'quantity_remaining' => 3,
            'quantity_reserved' => 0,
        ]);
    }

    public function test_disabling_simulator_config_restores_normal_offline_behavior(): void
    {
        config(['vending.simulator_machine_code' => '']);

        $machine = Machine::create([
            'machine_code' => 'simulator',
            'name' => 'Vending-Simulator-1',
            'location' => 'Virtual',
            'status' => 'ONLINE',
            'last_seen_at' => now()->subSeconds(60),
            'temperature_threshold' => 100,
        ]);

        app(MachinePresenceService::class)->syncStaleMachines();

        $this->assertSame('OFFLINE', $machine->fresh()->status);
    }
}
