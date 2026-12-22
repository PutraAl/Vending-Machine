<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\MachineError;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class MachineErrorController extends Controller
{
    public function index(
        Request $request,
        Machine $machine
    ): JsonResponse {
        $validated = $request->validate([
            'status' => [
                'nullable',
                'in:all,resolved,unresolved',
            ],
            'severity' => [
                'nullable',
                'string',
                'max:20',
            ],
            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $alerts = MachineError::query()
            ->where('machine_id', $machine->id)
            ->when(
                ($validated['status'] ?? 'all') === 'resolved',
                fn ($query) => $query->whereNotNull('resolved_at')
            )
            ->when(
                ($validated['status'] ?? 'all') === 'unresolved',
                fn ($query) => $query->whereNull('resolved_at')
            )
            ->when(
                !empty($validated['severity']),
                fn ($query) => $query->where(
                    'severity',
                    $validated['severity']
                )
            )
            ->latest('created_at')
            ->paginate($validated['per_page'] ?? 15)
            ->through(fn ($alert) => [
                'id' => $alert->id,
                'machine_id' => $alert->machine_id,
                'type' => $alert->error_code,
                'message' => $alert->message,
                'severity' => $alert->severity,
                'occurred_at' => $alert->created_at,
                'resolved_at' => $alert->resolved_at,
                'status' => $alert->resolved_at
                    ? 'resolved'
                    : 'unresolved',
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Machine alerts retrieved successfully.',
            'data' => $alerts,
        ]);
    }

    public function resolve(
        Request $request,
        Machine $machine,
        MachineError $alert
    ): JsonResponse {
        abort_unless(
            (int) $alert->machine_id === (int) $machine->id,
            404
        );

        if ($alert->resolved_at === null) {
            $alert->update([
                'resolved_at' => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Machine alert resolved successfully.',
            'data' => [
                'id' => $alert->id,
                'machine_id' => $alert->machine_id,
                'type' => $alert->error_code,
                'message' => $alert->message,
                'severity' => $alert->severity,
                'occurred_at' => $alert->created_at,
                'resolved_at' => $alert->resolved_at,
                'status' => 'resolved',
            ],
        ]);
    }
}
