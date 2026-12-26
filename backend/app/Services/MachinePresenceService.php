<?php

namespace App\Services;

use App\Models\Machine;
use Illuminate\Support\Carbon;

class MachinePresenceService
{
    public function offlineTimeoutSeconds(): int
    {
        return max(5, (int) config('vending.machine_offline_timeout_seconds', 60));
    }

    public function temperatureStaleSeconds(): int
    {
        return max(5, (int) config('vending.temperature_stale_seconds', 30));
    }

    public function markOnline(Machine $machine, ?Carbon $seenAt = null): Machine
    {
        $machine->forceFill([
            'status' => 'ONLINE',
            'last_seen_at' => $seenAt ?? now(),
        ])->save();

        return $machine;
    }

    public function markOffline(Machine $machine): Machine
    {
        $machine->forceFill([
            'status' => 'OFFLINE',
        ])->save();

        return $machine;
    }

    public function syncStaleMachines(?int $timeoutSeconds = null): int
    {
        $cutoff = now()->subSeconds($timeoutSeconds ?? $this->offlineTimeoutSeconds());

        return Machine::query()
            ->where('status', 'ONLINE')
            ->where(function ($query) use ($cutoff): void {
                $query->whereNull('last_seen_at')
                    ->orWhere('last_seen_at', '<', $cutoff);
            })
            ->update([
                'status' => 'OFFLINE',
                'updated_at' => now(),
            ]);
    }

    public function syncMachine(Machine $machine, ?int $timeoutSeconds = null): Machine
    {
        $cutoff = now()->subSeconds($timeoutSeconds ?? $this->offlineTimeoutSeconds());

        if (
            $machine->status === 'ONLINE'
            && ($machine->last_seen_at === null || $machine->last_seen_at->lt($cutoff))
        ) {
            $machine->forceFill([
                'status' => 'OFFLINE',
            ])->save();
        }

        return $machine;
    }
}
