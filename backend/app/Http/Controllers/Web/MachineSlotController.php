<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMachineSlotRequest;
use App\Http\Requests\UpdateMachineSlotRequest;
use App\Models\Machine;
use App\Models\MachineSlot;
use App\Models\Product;
use App\Services\BatchInventoryService;
use App\Services\MachinePresenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use App\Http\Requests\StoreWebMachineSlotRequest;
use Illuminate\Support\Facades\DB;

class MachineSlotController extends Controller
{
    public function __construct(
        private readonly BatchInventoryService $batchInventoryService,
        private readonly MachinePresenceService $machinePresenceService
    ) {
    }
    // Halaman awal: pilih mesin.
    public function index(): View
    {
        $this->machinePresenceService->syncStaleMachines();

        $machines = Machine::query()
            ->withCount('slots')
            ->with('slots')
            ->orderBy('machine_code')
            ->get();

        return view('stock-slots.index', compact('machines'));
    }

    // Halaman detail slot milik mesin terpilih.
    public function showMachine(Machine $machine): View
    {
        $nextSlotCode = $this->generateNextSlotCode($machine);
        $now = now();

        $slots = $machine->slots()
            ->with([
                'product.category',
                'batches' => function ($query) {
                    $query->whereIn('restock_status', ['COMPLETED', 'OPENING_BALANCE'])
                        ->where('quantity_remaining', '>', 0)
                        ->orderBy('expires_at');
                },
            ])
            ->orderBy('slot_code')
            ->get();

        $slotMeta = [];

        foreach ($slots as $slot) {
            $productBatches = $slot->batches->filter(
                fn ($batch): bool => (int) $batch->product_id === (int) $slot->product_id
            );

            $freshBatches = $productBatches->filter(
                fn ($batch): bool => $batch->expires_at === null || $batch->expires_at->gt($now)
            );

            $expiredBatches = $productBatches->filter(
                fn ($batch): bool => $batch->expires_at !== null && $batch->expires_at->lte($now)
            );

            $freshQty = (int) $freshBatches->sum(
                fn ($batch): int => max(0, (int) $batch->quantity_remaining - (int) $batch->quantity_reserved)
            );

            $expiredQty = (int) $expiredBatches->sum(fn ($batch): int => (int) $batch->quantity_remaining);

            $earliestFresh = $freshBatches
                ->filter(fn ($batch): bool => $batch->expires_at !== null)
                ->sortBy('expires_at')
                ->first();

            $earliestExpired = $expiredBatches->sortBy('expires_at')->first();

            if ($slot->current_qty <= 0) {
                $shelfStatus = 'empty';
            } elseif ($freshQty === 0 && $expiredQty > 0) {
                $shelfStatus = 'expired';
            } elseif ($expiredQty > 0) {
                $shelfStatus = 'near_expiry';
            } elseif ($earliestFresh && $earliestFresh->shelfLifeStatus($now) === 'near_expiry') {
                $shelfStatus = 'near_expiry';
            } else {
                $shelfStatus = 'safe';
            }

            $slotMeta[$slot->id] = [
                'fresh_qty' => $freshQty,
                'expired_qty' => $expiredQty,
                'shelf_status' => $shelfStatus,
                'earliest_expires_at' => $earliestFresh?->expires_at ?? $earliestExpired?->expires_at,
            ];
        }

        $products = Product::query()
            ->whereRaw('"is_active" IS TRUE')
            ->orderBy('name')
            ->get();

        $defaultShelfLifeMinutes = (int) config('vending.default_shelf_life_minutes', 1440);

        return view('stock-slots.show', compact(
            'machine',
            'slots',
            'slotMeta',
            'products',
            'nextSlotCode',
            'defaultShelfLifeMinutes'
        ));
    }

    // Restok atau segarkan batch stok baru untuk slot terpilih.
    public function restock(
        Request $request,
        MachineSlot $slot
    ): RedirectResponse {
        $validated = $request->validate([
            'mode' => ['required', 'in:replace,add'],
            'quantity' => ['required', 'integer', 'min:1'],
            'shelf_life_minutes' => ['nullable', 'integer', 'min:1', 'max:525600'],
        ]);

        try {
            DB::transaction(function () use ($slot, $validated, $request): void {
                $lockedSlot = MachineSlot::query()
                    ->whereKey($slot->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->batchInventoryService->restockSlot(
                    $lockedSlot,
                    (int) $validated['quantity'],
                    isset($validated['shelf_life_minutes']) ? (int) $validated['shelf_life_minutes'] : null,
                    (string) $validated['mode'],
                    $request->user()?->id
                );
            });
        } catch (ValidationException $exception) {
            return redirect()
                ->route('stock-slots.machine', ['machine' => $slot->machine_id])
                ->with('error', collect($exception->errors())->flatten()->first() ?? 'Restok gagal.');
        }

        $actionText = $validated['mode'] === 'replace'
            ? "Stok & batch slot {$slot->slot_code} berhasil disegarkan dengan masa simpan baru."
            : "Stok slot {$slot->slot_code} berhasil ditambahkan dengan batch baru.";

        return redirect()
            ->route('stock-slots.machine', ['machine' => $slot->machine_id])
            ->with('success', $actionText);
    }

    // Tambah slot untuk mesin terpilih.
    public function storeForMachine(
        StoreWebMachineSlotRequest $request,
        Machine $machine
    ): RedirectResponse {
        $data = $request->validated();

        DB::transaction(function () use ($machine, $data, $request) {
            // Mengunci mesin selama proses pembuatan kode.
            Machine::query()
                ->whereKey($machine->id)
                ->lockForUpdate()
                ->firstOrFail();

            $slotCode = $this->generateNextSlotCode($machine);

            $slot = $machine->slots()->create([
                ...$data,
                'slot_code' => $slotCode,
            ]);

            $this->batchInventoryService->syncSlotBatches(
                $slot,
                $request->user()?->id,
                'OPENING_BALANCE'
            );
        });

        return redirect()
            ->route('stock-slots.machine', [
                'machine' => $machine->id,
            ])
            ->with('success', 'Slot berhasil ditambahkan.');
    }
    // Edit slot tanpa memindahkannya ke mesin lain.
    public function update(
        UpdateMachineSlotRequest $request,
        MachineSlot $slot
    ): RedirectResponse {
        $data = $request->validated();

        if ((int) $data['machine_id'] !== (int) $slot->machine_id) {
            return back()->with(
                'error',
                'Slot tidak dapat dipindahkan ke mesin lain melalui formulir ini.'
            );
        }

        // Stok fisik tidak boleh lebih kecil dari stok yang direservasi.
        if ((int) $data['current_qty'] < $slot->hold_qty) {
            return back()
                ->withInput()
                ->with(
                    'error',
                    'Stok tidak boleh lebih rendah dari jumlah yang sedang direservasi.'
                );
        }

        // Machine ID tidak perlu diubah pada proses edit.
        unset($data['machine_id']);

        $errorMessage = DB::transaction(function () use ($slot, $data, $request): ?string {
            $lockedSlot = MachineSlot::query()
                ->whereKey($slot->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $data['current_qty'] < $lockedSlot->hold_qty) {
                return 'Stok tidak boleh lebih rendah dari jumlah yang sedang direservasi.';
            }

            if (
                isset($data['product_id'])
                && (int) $data['product_id'] !== (int) $lockedSlot->product_id
                && $lockedSlot->hold_qty > 0
            ) {
                return 'Produk tidak dapat diganti karena slot masih memiliki stok yang sedang direservasi.';
            }

            $lockedSlot->update($data);

            $this->batchInventoryService->syncSlotBatches(
                $lockedSlot->fresh(),
                $request->user()?->id,
                'COMPLETED'
            );

            return null;
        });

        if ($errorMessage !== null) {
            return back()
                ->withInput()
                ->with('error', $errorMessage);
        }

        return redirect()
            ->route('stock-slots.machine', ['machine' => $slot->machine_id])
            ->with('success', 'Slot berhasil diperbarui.');
    }

    // Hapus slot dengan pemeriksaan stok dan reservasi.
    public function destroy(MachineSlot $slot): RedirectResponse
    {
        $machineId = $slot->machine_id;

        if ($slot->hold_qty > 0) {
            return redirect()
                ->route('stock-slots.machine', ['machine' => $machineId])
                ->with(
                    'error',
                    'Slot tidak dapat dihapus karena masih memiliki stok yang direservasi.'
                );
        }

        if ($slot->current_qty > 0) {
            return redirect()
                ->route('stock-slots.machine', ['machine' => $machineId])
                ->with(
                    'error',
                    'Kosongkan stok slot terlebih dahulu sebelum menghapusnya.'
                );
        }

        try {
            $slot->delete();

            return redirect()
                ->route('stock-slots.machine', ['machine' => $machineId])
                ->with('success', 'Slot berhasil dihapus.');
        } catch (\Throwable $e) {
            return redirect()
                ->route('stock-slots.machine', ['machine' => $machineId])
                ->with(
                    'error',
                    'Slot tidak dapat dihapus karena masih digunakan oleh data lain.'
                );
        }
    }

    private function generateNextSlotCode(Machine $machine): string
    {
        $highestNumber = 0;

        $existingCodes = $machine->slots()->pluck('slot_code');

        foreach ($existingCodes as $code) {
            if (preg_match('/^A(\d+)$/i', $code, $matches)) {
                $highestNumber = max(
                    $highestNumber,
                    (int) $matches[1]
                );
            }
        }

        return 'A' . str_pad(
            (string) ($highestNumber + 1),
            2,
            '0',
            STR_PAD_LEFT
        );
    }
}
