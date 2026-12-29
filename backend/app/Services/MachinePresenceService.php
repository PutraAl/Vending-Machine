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

    public function ensureSimulatorOnline(): ?Machine
    {
        $simulatorCode = Machine::configuredSimulatorCode();

        if ($simulatorCode === null) {
            return null;
        }

        $machine = Machine::query()
            ->whereRaw('LOWER(machine_code) = ?', [strtolower($simulatorCode)])
            ->first();

        if (! $machine) {
            return null;
        }

        if (
            $machine->status !== 'ONLINE'
            || $machine->last_seen_at === null
            || $machine->last_seen_at->lt(now()->subSeconds(5))
        ) {
            $machine->forceFill([
                'status' => 'ONLINE',
                'last_seen_at' => now(),
            ])->save();
        }

        return $machine;
    }

    public function markOffline(Machine $machine): Machine
    {
        if ($machine->isAlwaysOnlineSimulator()) {
            $this->ensureSimulatorOnline();

            return $machine->refresh();
        }

        $machine->forceFill([
            'status' => 'OFFLINE',
        ])->save();

        return $machine;
    }

    public function syncStaleMachines(?int $timeoutSeconds = null): int
    {
        $this->ensureSimulatorOnline();

        $cutoff = now()->subSeconds($timeoutSeconds ?? $this->offlineTimeoutSeconds());
        $simulatorCode = Machine::configuredSimulatorCode();

        $query = Machine::query()
            ->where('status', 'ONLINE')
            ->where(function ($query) use ($cutoff): void {
                $query->whereNull('last_seen_at')
                    ->orWhere('last_seen_at', '<', $cutoff);
            });

        if ($simulatorCode !== null) {
            $query->whereRaw('LOWER(machine_code) <> ?', [strtolower($simulatorCode)]);
        }

        return $query->update([
            'status' => 'OFFLINE',
            'updated_at' => now(),
        ]);
    }

    public function syncMachine(Machine $machine, ?int $timeoutSeconds = null): Machine
    {
        if ($machine->isAlwaysOnlineSimulator()) {
            if (
                $machine->status !== 'ONLINE'
                || $machine->last_seen_at === null
                || $machine->last_seen_at->lt(now()->subSeconds(5))
            ) {
                $machine->forceFill([
                    'status' => 'ONLINE',
                    'last_seen_at' => now(),
                ])->save();
            }

            return $machine;
        }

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
