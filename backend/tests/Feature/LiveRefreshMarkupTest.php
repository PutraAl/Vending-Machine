<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveRefreshMarkupTest extends TestCase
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

    public function test_monitoring_pages_render_auto_live_refresh_markup(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $machine = Machine::create([
            'machine_code' => 'VM-901',
            'name' => 'Mesin Live Test',
            'location' => 'Lab IoT',
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'temperature_threshold' => 80,
        ]);

        $pages = [
            ['/dashboard', ['dashboard-content'], false],
            ['/machines', ['machines-table'], true],
            ['/telemetry', ['telemetry-summary', 'telemetry-history'], false],
            ['/dispensing', ['dispensing-summary', 'dispensing-history'], false],
            ['/machine-errors', ['errors-summary', 'errors-history'], false],
            ['/orders', ['orders-summary', 'orders-history'], false],
            ['/stock-slots', ['stock-slots-machines'], false],
            ["/stock-slots/machines/{$machine->id}", ['stock-slots-card'], true],
            ['/machine-reports', ['machine-reports-table'], false],
        ];

        foreach ($pages as [$url, $regions, $expectPauseModal]) {
            $response = $this->actingAs($admin)->get($url);

            $response->assertOk();
            $response->assertSee('data-live-refresh="5000"', false);
            $response->assertSee('X-Live-Refresh', false);

            foreach ($regions as $region) {
                $response->assertSee("data-live-region=\"{$region}\"", false);
            }

            if ($expectPauseModal) {
                $response->assertSee('data-live-pause-modal', false);
            }
        }
    }

    public function test_stock_slots_index_syncs_stale_online_machine_to_offline(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $machine = Machine::create([
            'machine_code' => 'VM-902',
            'name' => 'Mesin Stale Test',
            'location' => 'Koridor A',
            'status' => 'ONLINE',
            'last_seen_at' => now()->subSeconds(60),
            'temperature_threshold' => 80,
        ]);

        $response = $this->actingAs($admin)->get('/stock-slots');

        $response->assertOk();
        $response->assertSee('OFFLINE');

        $this->assertSame('OFFLINE', $machine->fresh()->status);
    }

    public function test_customer_order_page_uses_five_second_catalog_polling(): void
    {
        $response = $this->get('/order');

        $response->assertOk();
        $response->assertSee('this.refreshCatalog(true);', false);
        $response->assertSee('}, 5000);', false);
        $response->assertSee('visibilitychange', false);
    }
}
