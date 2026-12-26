<?php

namespace App\Console\Commands;

use App\Services\MachinePresenceService;
use Illuminate\Console\Command;

class SyncMachineStatusCommand extends Command
{
    protected $signature = 'vending:sync-machine-status
                            {--timeout= : Override offline timeout in seconds}';

    protected $description = 'Mark machines OFFLINE when no MQTT heartbeat has been received within the timeout window.';

    public function __construct(
        private readonly MachinePresenceService $machinePresenceService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $rawTimeout = $this->option('timeout');
        $timeout = null;

        if ($rawTimeout !== null && $rawTimeout !== '') {
            $parsed = filter_var($rawTimeout, FILTER_VALIDATE_INT);

            if ($parsed === false || $parsed < 1) {
                $this->error('The --timeout option must be a positive integer.');

                return self::FAILURE;
            }

            $timeout = (int) $parsed;
        }

        $effectiveTimeout = $timeout ?? $this->machinePresenceService->offlineTimeoutSeconds();
        $updated = $this->machinePresenceService->syncStaleMachines($effectiveTimeout);

        $this->info("Marked {$updated} stale machine(s) OFFLINE (timeout: {$effectiveTimeout}s).");

        return self::SUCCESS;
    }
}
