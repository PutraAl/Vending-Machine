<?php

namespace Tests\Feature;

use App\Models\Dispense;
use App\Models\Machine;
use App\Models\MachineError;
use App\Models\MachineSlot;
use App\Models\MachineSlotBatch;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Telemetry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotificationFeedTest extends TestCase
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
        ]);
    }

    private function createProduct(string $name = 'Ayam Goreng'): Product
    {
        $category = ProductCategory::firstOrCreate(['name' => 'Makanan Berat']);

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

    public function test_guest_cannot_access_notification_feed(): void
    {
        $this->get('/notifications/feed')
            ->assertRedirect('/login');

        $this->getJson('/notifications/feed')
            ->assertUnauthorized();
    }

    public function test_admin_receives_sorted_live_operational_alerts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct();

        $staleMachine = Machine::create([
            'machine_code' => 'VM-OFF',
            'name' => 'Mesin Stale',
            'location' => 'Lobby',
            'status' => 'ONLINE',
            'last_seen_at' => now()->subSeconds(90),
            'temperature_threshold' => 80,
        ]);

        $hotMachine = Machine::create([
            'machine_code' => 'VM-HOT',
            'name' => 'Mesin Panas',
            'location' => 'Kantin',
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'temperature_threshold' => 70,
        ]);

        Telemetry::create([
            'machine_id' => $hotMachine->id,
            'temperature' => 88.5,
            'state' => 'IDLE',
            'created_at' => now(),
        ]);

        MachineError::create([
            'machine_id' => $hotMachine->id,
            'error_code' => 'E-MOTOR',
            'message' => 'Motor macet',
            'severity' => 'critical',
            'created_at' => now(),
            'resolved_at' => null,
        ]);

        MachineError::create([
            'machine_id' => $hotMachine->id,
            'error_code' => 'E-OLD',
            'message' => 'Sudah selesai',
            'severity' => 'critical',
            'created_at' => now()->subHour(),
            'resolved_at' => now(),
        ]);

        $expiredSlot = MachineSlot::create([
            'machine_id' => $hotMachine->id,
            'product_id' => $product->id,
            'slot_code' => 'A01',
            'capacity' => 5,
            'current_qty' => 2,
            'hold_qty' => 0,
        ]);

        MachineSlotBatch::create([
            'machine_id' => $hotMachine->id,
            'slot_id' => $expiredSlot->id,
            'product_id' => $product->id,
            'quantity_added' => 2,
            'quantity_remaining' => 2,
            'quantity_reserved' => 0,
            'filled_at' => now()->subHours(5),
            'shelf_life_minutes' => 120,
            'expires_at' => now()->subMinutes(15),
            'restock_status' => 'COMPLETED',
            'performed_by' => $admin->id,
        ]);

        $order = Order::create([
            'order_code' => 'ORD-FAIL-01',
            'machine_id' => $hotMachine->id,
            'status' => 'FAILED',
            'total_amount' => 15000,
        ]);

        Dispense::create([
            'order_id' => $order->id,
            'machine_id' => $hotMachine->id,
            'slot_id' => $expiredSlot->id,
            'status' => 'FAILED',
            'started_at' => now()->subMinutes(10),
            'completed_at' => now()->subMinutes(9),
        ]);

        $response = $this->actingAs($admin)->getJson('/notifications/feed');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $data = $response->json('data');
        $items = collect($data['items']);
        $categories = $items->pluck('category')->all();

        $this->assertSame('OFFLINE', $staleMachine->fresh()->status);
        $this->assertContains('machine_error', $categories);
        $this->assertContains('machine_offline', $categories);
        $this->assertContains('temperature_high', $categories);
        $this->assertContains('batch_expired', $categories);
        $this->assertContains('low_stock', $categories);
        $this->assertContains('dispense_failed', $categories);

        // Resolved error tidak boleh muncul
        $this->assertFalse(
            $items->contains(fn (array $item): bool => str_contains($item['title'], 'E-OLD'))
        );

        // Critical harus selalu berada sebelum warning
        $severities = $items->pluck('severity')->all();
        $firstWarningIndex = array_search('warning', $severities, true);
        if ($firstWarningIndex !== false) {
            for ($i = $firstWarningIndex; $i < count($severities); $i++) {
                $this->assertNotSame('critical', $severities[$i]);
            }
        }
    }

    public function test_notification_urls_respect_user_roles(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'operator']);
        $technician = User::factory()->create(['role' => 'technician']);
        $owner = User::factory()->create(['role' => 'owner']);
        $product = $this->createProduct('Nasi Goreng');

        $machine = Machine::create([
            'machine_code' => 'VM-ROLE',
            'name' => 'Mesin Role',
            'location' => 'Gd. A',
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'temperature_threshold' => 80,
        ]);

        $slot = MachineSlot::create([
            'machine_id' => $machine->id,
            'product_id' => $product->id,
            'slot_code' => 'B01',
            'capacity' => 5,
            'current_qty' => 2,
            'hold_qty' => 0,
        ]);

        MachineSlotBatch::create([
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 2,
            'quantity_remaining' => 2,
            'quantity_reserved' => 0,
            'filled_at' => now()->subHours(4),
            'shelf_life_minutes' => 120,
            'expires_at' => now()->subMinutes(10),
            'restock_status' => 'COMPLETED',
            'performed_by' => $admin->id,
        ]);

        $order = Order::create([
            'order_code' => 'ORD-ROLE-01',
            'machine_id' => $machine->id,
            'status' => 'FAILED',
            'total_amount' => 15000,
        ]);

        Dispense::create([
            'order_id' => $order->id,
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'status' => 'FAILED',
            'started_at' => now()->subMinutes(5),
        ]);

        // Operator -> stock-slots untuk batch & low_stock, dispensing untuk failed dispense
        $opItems = collect($this->actingAs($operator)->getJson('/notifications/feed')->json('data.items'));
        $this->assertStringContainsString("/stock-slots/machines/{$machine->id}", $opItems->firstWhere('category', 'batch_expired')['url']);
        $this->assertStringContainsString("/stock-slots/machines/{$machine->id}", $opItems->firstWhere('category', 'low_stock')['url']);
        $this->assertStringContainsString('/dispensing?status=FAILED', $opItems->firstWhere('category', 'dispense_failed')['url']);

        // Technician -> machine-reports untuk batch_expired, dashboard untuk low_stock, dispensing untuk failed dispense
        $techItems = collect($this->actingAs($technician)->getJson('/notifications/feed')->json('data.items'));
        $this->assertStringContainsString('/machine-reports', $techItems->firstWhere('category', 'batch_expired')['url']);
        $this->assertStringContainsString('/dashboard', $techItems->firstWhere('category', 'low_stock')['url']);
        $this->assertStringContainsString('/dispensing?status=FAILED', $techItems->firstWhere('category', 'dispense_failed')['url']);

        // Owner -> orders untuk failed dispense, dashboard untuk slot/batch
        $ownerItems = collect($this->actingAs($owner)->getJson('/notifications/feed')->json('data.items'));
        $this->assertStringContainsString('/orders?status=FAILED', $ownerItems->firstWhere('category', 'dispense_failed')['url']);
        $this->assertStringContainsString('/dashboard', $ownerItems->firstWhere('category', 'batch_expired')['url']);
        $this->assertStringContainsString('/dashboard', $ownerItems->firstWhere('category', 'low_stock')['url']);
    }

    public function test_dashboard_renders_interactive_notification_bell(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('aria-label="Notifikasi"', false);
        $response->assertSee('notifications\/feed', false);
        $response->assertSee('data-live-pause-modal', false);
    }
}
