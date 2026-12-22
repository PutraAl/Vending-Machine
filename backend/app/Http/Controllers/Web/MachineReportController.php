<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\MachineError;
use App\Models\MachineSlotBatch;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MachineReportController extends Controller
{
    /**
     * Halaman laporan per mesin: riwayat alert, riwayat restok, masa simpan.
     * Tampilan dari endpoint API:
     *  - /api/v1/machines/{machine}/alerts
     *  - /api/v1/machines/{machine}/restocks
     *  - /api/v1/machines/{machine}/shelf-life
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $canViewAlerts = $user->hasRole('admin', 'technician');

        $tabs = $canViewAlerts
            ? ['alerts', 'restocks', 'shelf-life']
            : ['restocks', 'shelf-life'];

        $validated = $request->validate([
            'machine_id' => ['nullable', 'integer'],
            'tab' => ['nullable', 'in:alerts,restocks,shelf-life'],
            'status' => ['nullable', 'string', 'max:20'],
            'slot_id' => ['nullable', 'integer'],
        ]);

        $machines = Machine::query()
            ->orderBy('id')
            ->get(['id', 'machine_code', 'name']);

        $machine = isset($validated['machine_id'])
            ? $machines->firstWhere('id', (int) $validated['machine_id'])
            : $machines->first();

        $tab = in_array($validated['tab'] ?? null, $tabs, true)
            ? $validated['tab']
            : $tabs[0];

        $status = $validated['status'] ?? '';
        $slotId = $validated['slot_id'] ?? null;

        $slots = collect();
        $alerts = null;
        $restocks = null;
        $shelfLife = collect();
        $now = now();

        if ($machine !== null) {
            $slots = $machine->slots()->orderBy('slot_code')->get(['id', 'slot_code']);

            if ($tab === 'alerts') {
                $alerts = MachineError::query()
                    ->where('machine_id', $machine->id)
                    ->when(
                        $status === 'resolved',
                        fn ($q) => $q->whereNotNull('resolved_at')
                    )
                    ->when(
                        $status === 'unresolved',
                        fn ($q) => $q->whereNull('resolved_at')
                    )
                    ->orderByDesc('created_at')
                    ->paginate(15)
                    ->withQueryString();
            } elseif ($tab === 'restocks') {
                $restocks = MachineSlotBatch::query()
                    ->with(['slot:id,slot_code', 'product:id,name', 'performer:id,name'])
                    ->where('machine_id', $machine->id)
                    ->when($slotId, fn ($q) => $q->where('slot_id', $slotId))
                    ->orderByDesc('filled_at')
                    ->paginate(15)
                    ->withQueryString();
            } else {
                $shelfLife = MachineSlotBatch::query()
                    ->with(['slot:id,slot_code', 'product:id,name'])
                    ->where('machine_id', $machine->id)
                    ->where('quantity_remaining', '>', 0)
                    ->when($slotId, fn ($q) => $q->where('slot_id', $slotId))
                    ->orderBy('expires_at')
                    ->get()
                    ->each(function (MachineSlotBatch $batch) use ($now) {
                        $batch->setAttribute('shelf_status', $batch->shelfLifeStatus($now));
                        $batch->setAttribute('remaining_seconds', $batch->remainingSeconds($now));
                    })
                    ->when(
                        in_array($status, ['safe', 'near_expiry', 'expired', 'unknown'], true),
                        fn ($c) => $c->where('shelf_status', $status)
                    )
                    ->values();
            }
        }

        return view('machine-reports.index', compact(
            'machines',
            'machine',
            'tab',
            'tabs',
            'status',
            'slotId',
            'slots',
            'alerts',
            'restocks',
            'shelfLife'
        ));
    }
}
