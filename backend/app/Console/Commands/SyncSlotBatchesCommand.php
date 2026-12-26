<?php

namespace App\Console\Commands;

use App\Models\MachineSlot;
use App\Services\BatchInventoryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncSlotBatchesCommand extends Command
{
    protected $signature = 'vending:sync-slot-batches
                            {--refresh-expired : Clear unreserved expired batches and create fresh batches matching current_qty}';

    protected $description = 'Backfill and synchronize active slot batches with each slot current_qty.';

    public function __construct(
        private readonly BatchInventoryService $batchInventoryService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $refreshExpired = (bool) $this->option('refresh-expired');

        $slots = MachineSlot::query()
            ->where('current_qty', '>', 0)
            ->orderBy('id')
            ->get();

        $synced = 0;

        foreach ($slots as $slot) {
            $diff = DB::transaction(function () use ($slot, $refreshExpired): int {
                $lockedSlot = MachineSlot::query()
                    ->whereKey($slot->id)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedSlot) {
                    return 0;
                }

                if ($refreshExpired) {
                    return $this->batchInventoryService->refreshExpiredBatchesForSlot(
                        $lockedSlot,
                        null
                    );
                }

                return $this->batchInventoryService->syncSlotBatches(
                    $lockedSlot,
                    null,
                    'OPENING_BALANCE'
                );
            });

            if ($diff !== 0) {
                $synced++;
                $this->line(
                    "Synced slot {$slot->slot_code} (machine #{$slot->machine_id}): "
                    . ($diff > 0 ? "+{$diff}" : (string) $diff)
                );
            }
        }

        $this->info("Synchronized {$synced} slot(s) out of {$slots->count()} stocked slot(s).");

        return self::SUCCESS;
    }
}
