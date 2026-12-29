<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMachineRequest;
use App\Http\Requests\UpdateMachineRequest;
use App\Models\Machine;
use App\Services\MachinePresenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class MachineController extends Controller
{
    public function __construct(
        private readonly MachinePresenceService $machinePresenceService
    ) {
    }

    public function index(): View
    {
        $this->machinePresenceService->syncStaleMachines();

        $machines = Machine::query()
            ->withCount('slots')
            ->latest()
            ->get();

        $nextMachineCode = $this->generateNextMachineCode();
        $offlineTimeoutSeconds = $this->machinePresenceService->offlineTimeoutSeconds();

        return view('machines.index', compact(
            'machines',
            'nextMachineCode',
            'offlineTimeoutSeconds'
        ));
    }

    public function store(StoreMachineRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['status'] = 'OFFLINE';

        $machine = Machine::create($data);

        if ($machine->isAlwaysOnlineSimulator()) {
            $this->machinePresenceService->syncMachine($machine);
        }

        return redirect()
            ->route('machines.index')
            ->with('success', 'Machine berhasil ditambahkan.');
    }

    public function update(
        UpdateMachineRequest $request,
        Machine $machine
    ): RedirectResponse {
        $data = $request->validated();
        unset($data['status']);

        $machine->update($data);

        return redirect()
            ->route('machines.index')
            ->with('success', 'Machine berhasil diperbarui.');
    }

    public function destroy(Machine $machine): RedirectResponse
    {
        if ($machine->slots()->exists()) {
            return redirect()
                ->route('machines.index')
                ->with(
                    'error',
                    'Machine tidak dapat dihapus karena masih memiliki slot.'
                );
        }

        $machine->delete();

        return redirect()
            ->route('machines.index')
            ->with('success', 'Machine berhasil dihapus.');
    }

    private function generateNextMachineCode(): string
    {
        $highestNumber = 0;

        $existingCodes = Machine::query()->pluck('machine_code');

        foreach ($existingCodes as $code) {
            if (preg_match('/^VM-?(\d+)$/i', (string) $code, $matches)) {
                $highestNumber = max(
                    $highestNumber,
                    (int) $matches[1]
                );
            }
        }

        return 'VM-' . str_pad(
            (string) ($highestNumber + 1),
            3,
            '0',
            STR_PAD_LEFT
        );
    }
}