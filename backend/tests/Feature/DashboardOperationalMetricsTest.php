<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\MachineError;
use App\Models\MachineSlot;
use App\Models\MachineSlotBatch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardOperationalMetricsTest extends TestCase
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
        ]);
    }

    private function createProduct(string $name = 'Nasi Goreng'): Product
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

    public function test_admin_dashboard_shows_urgent_metrics_quick_actions_and_clean_chrome(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct();

        $machine = Machine::create([
            'machine_code' => 'VM-301',
            'name' => 'Mesin Utama',
            'location' => 'Lobby',
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'temperature_threshold' => 80,
        ]);

        MachineError::create([
            'machine_id' => $machine->id,
            'error_code' => 'E-OPEN',
            'message' => 'Error aktif',
            'severity' => 'critical',
            'created_at' => now(),
            'resolved_at' => null,
        ]);

        MachineError::create([
            'machine_id' => $machine->id,
            'error_code' => 'E-DONE',
            'message' => 'Sudah selesai',
            'severity' => 'low',
            'created_at' => now()->subHour(),
            'resolved_at' => now(),
        ]);

        $slot = MachineSlot::create([
            'machine_id' => $machine->id,
            'product_id' => $product->id,
            'slot_code' => 'A01',
            'capacity' => 10,
            'current_qty' => 5,
            'hold_qty' => 0,
        ]);

        MachineSlotBatch::create([
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 2,
            'quantity_remaining' => 2,
            'quantity_reserved' => 0,
            'filled_at' => now()->subHours(5),
            'shelf_life_minutes' => 120,
            'expires_at' => now()->subMinutes(10),
            'restock_status' => 'COMPLETED',
            'performed_by' => $admin->id,
        ]);

        MachineSlotBatch::create([
            'machine_id' => $machine->id,
            'slot_id' => $slot->id,
            'product_id' => $product->id,
            'quantity_added' => 3,
            'quantity_remaining' => 3,
            'quantity_reserved' => 0,
            'filled_at' => now(),
            'shelf_life_minutes' => 240,
            'expires_at' => now()->addHours(4),
            'restock_status' => 'COMPLETED',
            'performed_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->get('/dashboard');

        $response->assertOk()
            ->assertSee('Perlu Tindakan')
            ->assertSee('1 error terbuka')
            ->assertSee('1 batch kedaluwarsa')
            ->assertSee('1 online · 0 offline')
            ->assertSee("stock-slots/machines/{$machine->id}", false)
            ->assertSee("telemetry?machine_id={$machine->id}", false)
            ->assertSee("/order?machine={$machine->machine_code}", false)
            ->assertDontSee('grid-bg');

        $content = $response->getContent();
        $this->assertSame(1, preg_match('/<header\b[^>]*>(.*?)<\/header>/s', $content, $headerMatches));
        $this->assertStringNotContainsString('IoT Control Center', $headerMatches[1]);
        $this->assertStringNotContainsString('Desktop user', $headerMatches[1]);
        $this->assertSame(1, substr_count($content, 'IoT Control Center'));
    }

    public function test_owner_dashboard_hides_operator_and_technician_quick_actions(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $machine = Machine::create([
            'machine_code' => 'VM-302',
            'name' => 'Mesin Owner',
            'location' => 'Kantin',
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'temperature_threshold' => 80,
        ]);

        $response = $this->actingAs($owner)->get('/dashboard');

        $response->assertOk()
            ->assertSee('Perlu Tindakan')
            ->assertSee('Buka Order')
            ->assertSee("/order?machine={$machine->machine_code}", false)
            ->assertDontSee('Kelola Slot')
            ->assertDontSee("telemetry?machine_id={$machine->id}", false);
    }
}
