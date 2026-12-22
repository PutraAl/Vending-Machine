<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\MachineSlot;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestockShelfLifeApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_restock_history_and_shelf_life(): void
    {
        $category = ProductCategory::firstOrCreate(['name' => 'Makanan']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Nasi Goreng',
            'price' => 15000,
            'is_active' => true,
        ]);
        $machine = Machine::create([
            'machine_code' => 'VM001',
            'name' => 'VM',
            'location' => 'Lobby',
            'status' => 'OFFLINE',
            'temperature_threshold' => 80,
        ]);
        $slot = MachineSlot::create([
            'machine_id' => $machine->id,
            'product_id' => $product->id,
            'slot_code' => 'A01',
            'current_qty' => 0,
            'capacity' => 20,
        ]);
        $user = User::factory()->create(['role' => 'operator']);

        $this->actingAs($user)
            ->postJson("/api/v1/machines/{$machine->id}/slots/{$slot->id}/restocks", [
                'quantity' => 5,
                'shelf_life_minutes' => 100,
            ])->assertCreated();

        $this->actingAs($user)
            ->getJson("/api/v1/machines/{$machine->id}/restocks")
            ->assertOk()
            ->assertJsonPath('data.data.0.product_name', 'Nasi Goreng')
            ->assertJsonPath('data.data.0.quantity', 5)
            ->assertJsonPath('data.data.0.status', 'completed');

        $this->actingAs($user)
            ->getJson("/api/v1/machines/{$machine->id}/shelf-life")
            ->assertOk()
            ->assertJsonPath('data.0.status', 'safe')
            ->assertJsonPath('data.0.shelf_life_minutes', 100);

        $this->travel(85)->minutes();
        $this->actingAs($user)
            ->getJson("/api/v1/machines/{$machine->id}/shelf-life")
            ->assertJsonPath('data.0.status', 'near_expiry');

        $this->travel(20)->minutes();
        $this->actingAs($user)
            ->getJson("/api/v1/machines/{$machine->id}/shelf-life")
            ->assertJsonPath('data.0.status', 'expired');

        // Halaman web
        $this->actingAs($user)
            ->get("/machine-reports?machine_id={$machine->id}&tab=shelf-life")
            ->assertOk()
            ->assertSee('Nasi Goreng')
            ->assertSee('Lewat batas');

        $this->actingAs($user)
            ->get("/machine-reports?machine_id={$machine->id}&tab=restocks")
            ->assertOk()
            ->assertSee('COMPLETED');

        // Operator tidak boleh melihat tab alert -> jatuh ke tab restok.
        $this->actingAs($user)
            ->get("/machine-reports?machine_id={$machine->id}&tab=alerts")
            ->assertOk()
            ->assertDontSee('Belum ada alert');
    }
}
