<?php

namespace App\Services;

use App\Models\Dispense;
use App\Models\Machine;
use App\Models\MachineError;
use App\Models\MachineSlot;
use App\Models\MachineSlotBatch;
use App\Models\User;
use Illuminate\Support\Carbon;

class NotificationFeedService
{
    private const SEVERITY_WEIGHT = [
        'critical' => 0,
        'warning' => 1,
        'info' => 2,
    ];

    public function __construct(
        private readonly MachinePresenceService $machinePresenceService
    ) {
    }

    /**
     * Bangun daftar notifikasi operasional real-time sesuai role user.
     *
     * @return array{
     *     total: int,
     *     critical_count: int,
     *     warning_count: int,
     *     generated_at: string,
     *     items: list<array{
     *         key: string,
     *         category: string,
     *         severity: string,
     *         title: string,
     *         message: string,
     *         time_label: string,
     *         time_exact: string,
     *         occurred_at: string|null,
     *         url: string
     *     }>
     * }
     */
    public function buildForUser(User $user): array
    {
        $this->machinePresenceService->syncStaleMachines();

        $now = now();
        $staleSeconds = $this->machinePresenceService->temperatureStaleSeconds();
        $items = [];

        // 1. Error mesin yang belum diselesaikan
        $unresolvedErrors = MachineError::query()
            ->with('machine')
            ->whereNull('resolved_at')
            ->orderByDesc('created_at')
            ->limit(8)
            ->get();

        foreach ($unresolvedErrors as $error) {
            $severityRaw = strtolower((string) $error->severity);
            $severity = in_array($severityRaw, ['critical', 'high', 'error'], true)
                ? 'critical'
                : 'warning';

            $machineCode = $error->machine?->machine_code ?? 'Mesin';
            $errorCode = $error->error_code ?: 'UNKNOWN';

            $items[] = $this->makeItem(
                key: "error:{$error->id}",
                category: 'machine_error',
                severity: $severity,
                title: "Error {$machineCode}: {$errorCode}",
                message: $error->message ?: 'Terjadi error pada mesin yang belum diselesaikan.',
                occurredAt: $error->created_at,
                url: route('machine-errors.index', ['resolution' => 'open'])
            );
        }

        // 2. Mesin offline
        $offlineMachines = Machine::query()
            ->where('status', 'OFFLINE')
            ->orderByDesc('last_seen_at')
            ->limit(6)
            ->get();

        foreach ($offlineMachines as $machine) {
            $lastSeenText = $machine->last_seen_at
                ? 'Terakhir aktif ' . $machine->last_seen_at->formatLocal('H:i:s') . ' WIB'
                : 'Belum ada sinyal MQTT';

            $items[] = $this->makeItem(
                key: "offline:{$machine->id}:" . ($machine->last_seen_at?->getTimestamp() ?? 0),
                category: 'machine_offline',
                severity: 'critical',
                title: "Mesin {$machine->machine_code} OFFLINE",
                message: ($machine->name ?: $machine->machine_code) . ' · ' . $lastSeenText,
                occurredAt: $machine->last_seen_at ?? $machine->updated_at,
                url: route('machines.index')
            );
        }

        // 3. Peringatan suhu tinggi (hanya telemetry segar)
        $machinesWithTemp = Machine::query()
            ->with('latestTemperatureTelemetry')
            ->get();

        $freshCutoff = $now->copy()->subSeconds($staleSeconds);

        foreach ($machinesWithTemp as $machine) {
            $telemetry = $machine->latestTemperatureTelemetry;

            if (
                $telemetry === null
                || $telemetry->temperature === null
                || $telemetry->created_at === null
                || $telemetry->created_at->lt($freshCutoff)
            ) {
                continue;
            }

            $temp = (float) $telemetry->temperature;
            $threshold = (float) $machine->temperature_threshold;

            if ($temp <= $threshold) {
                continue;
            }

            $items[] = $this->makeItem(
                key: "temp_high:{$machine->id}:{$telemetry->id}",
                category: 'temperature_high',
                severity: 'critical',
                title: "Suhu Tinggi · {$machine->machine_code}",
                message: sprintf('Suhu %.1f°C melebihi batas %.1f°C', $temp, $threshold),
                occurredAt: $telemetry->created_at,
                url: route('telemetry.index', [
                    'machine_id' => $machine->id,
                    'type' => 'temperature',
                ])
            );
        }

        // 4. Batch stok kedaluwarsa & mendekati kedaluwarsa
        $batches = MachineSlotBatch::query()
            ->with(['machine', 'slot', 'product'])
            ->whereIn('restock_status', ['COMPLETED', 'OPENING_BALANCE'])
            ->where('quantity_remaining', '>', 0)
            ->whereNotNull('expires_at')
            ->orderBy('expires_at')
            ->limit(20)
            ->get();

        $batchAlertCount = 0;

        foreach ($batches as $batch) {
            if ($batchAlertCount >= 6) {
                break;
            }

            $status = $batch->shelfLifeStatus($now);

            if (! in_array($status, ['expired', 'near_expiry'], true)) {
                continue;
            }

            $batchAlertCount++;
            $severity = $status === 'expired' ? 'critical' : 'warning';
            $label = $status === 'expired' ? 'Stok Kedaluwarsa' : 'Mendekati Kedaluwarsa';
            $machineCode = $batch->machine?->machine_code ?? 'Mesin';
            $slotCode = $batch->slot?->slot_code ?? '-';
            $productName = $batch->product?->name ?? 'Produk';

            if ($user->hasRole('admin', 'operator')) {
                $batchUrl = route('stock-slots.machine', ['machine' => $batch->machine_id]);
            } elseif ($user->hasRole('technician')) {
                $batchUrl = route('machine-reports.index', [
                    'machine_id' => $batch->machine_id,
                    'tab' => 'shelf-life',
                ]);
            } else {
                $batchUrl = route('dashboard');
            }

            $items[] = $this->makeItem(
                key: "batch:{$status}:{$batch->id}:{$batch->quantity_remaining}",
                category: $status === 'expired' ? 'batch_expired' : 'batch_near_expiry',
                severity: $severity,
                title: "{$label} · {$machineCode} ({$slotCode})",
                message: "{$productName} ({$batch->quantity_remaining} unit) · batas " . $batch->expires_at->formatLocal('d M H:i') . ' WIB',
                occurredAt: $batch->expires_at,
                url: $batchUrl
            );
        }

        // 5. Slot stok habis / menipis (<= 3 unit)
        $lowStockSlots = MachineSlot::query()
            ->with(['machine', 'product'])
            ->whereRaw('(current_qty - hold_qty) <= ?', [3])
            ->orderByRaw('(current_qty - hold_qty) ASC')
            ->orderBy('slot_code')
            ->limit(6)
            ->get();

        foreach ($lowStockSlots as $slot) {
            $available = $slot->availableQuantity();
            $severity = $available === 0 ? 'critical' : 'warning';
            $label = $available === 0 ? 'Stok Habis' : 'Stok Menipis';
            $machineCode = $slot->machine?->machine_code ?? 'Mesin';
            $productName = $slot->product?->name ?? 'Slot belum ada produk';

            $slotUrl = $user->hasRole('admin', 'operator')
                ? route('stock-slots.machine', ['machine' => $slot->machine_id])
                : route('dashboard');

            $items[] = $this->makeItem(
                key: "low_stock:{$slot->id}:{$available}",
                category: 'low_stock',
                severity: $severity,
                title: "{$label} · {$machineCode} ({$slot->slot_code})",
                message: "{$productName}, tersisa {$available} dari {$slot->capacity} unit",
                occurredAt: $slot->updated_at,
                url: $slotUrl
            );
        }

        // 6. Dispense gagal dalam 24 jam terakhir
        $failedDispenses = Dispense::query()
            ->with(['machine', 'order'])
            ->where('status', 'FAILED')
            ->where('created_at', '>=', $now->copy()->subHours(24))
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        foreach ($failedDispenses as $dispense) {
            $machineCode = $dispense->machine?->machine_code ?? 'Mesin';
            $orderRef = $dispense->order?->order_code ?? ('#' . $dispense->order_id);

            if ($user->hasRole('admin', 'operator', 'technician')) {
                $dispenseUrl = route('dispensing.index', ['status' => 'FAILED']);
            } elseif ($user->hasRole('owner')) {
                $dispenseUrl = route('orders.index', ['status' => 'FAILED']);
            } else {
                $dispenseUrl = route('dashboard');
            }

            $items[] = $this->makeItem(
                key: "dispense_failed:{$dispense->id}",
                category: 'dispense_failed',
                severity: 'critical',
                title: "Dispense Gagal · {$machineCode}",
                message: "Order {$orderRef} gagal keluar, perlu pengecekan",
                occurredAt: $dispense->completed_at ?? $dispense->updated_at ?? $dispense->created_at,
                url: $dispenseUrl
            );
        }

        usort($items, function (array $a, array $b): int {
            $weightA = self::SEVERITY_WEIGHT[$a['severity']] ?? 9;
            $weightB = self::SEVERITY_WEIGHT[$b['severity']] ?? 9;

            if ($weightA !== $weightB) {
                return $weightA <=> $weightB;
            }

            return $b['_timestamp'] <=> $a['_timestamp'];
        });

        $items = array_slice($items, 0, 20);

        $criticalCount = 0;
        $warningCount = 0;

        $normalizedItems = array_map(function (array $item) use (&$criticalCount, &$warningCount): array {
            if ($item['severity'] === 'critical') {
                $criticalCount++;
            } elseif ($item['severity'] === 'warning') {
                $warningCount++;
            }

            unset($item['_timestamp']);

            return $item;
        }, $items);

        return [
            'total' => count($normalizedItems),
            'critical_count' => $criticalCount,
            'warning_count' => $warningCount,
            'generated_at' => $now->formatLocal('H:i:s') . ' WIB',
            'items' => array_values($normalizedItems),
        ];
    }

    /**
     * @return array{
     *     key: string,
     *     category: string,
     *     severity: string,
     *     title: string,
     *     message: string,
     *     time_label: string,
     *     time_exact: string,
     *     occurred_at: string|null,
     *     url: string,
     *     _timestamp: int
     * }
     */
    private function makeItem(
        string $key,
        string $category,
        string $severity,
        string $title,
        string $message,
        ?Carbon $occurredAt,
        string $url
    ): array {
        return [
            'key' => $key,
            'category' => $category,
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'time_label' => $occurredAt ? $occurredAt->diffForHumans() : 'Baru saja',
            'time_exact' => $occurredAt ? $occurredAt->formatLocal('d M Y, H:i:s') . ' WIB' : '-',
            'occurred_at' => $occurredAt?->toIso8601String(),
            'url' => $url,
            '_timestamp' => $occurredAt?->getTimestamp() ?? 0,
        ];
    }
}
