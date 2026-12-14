<?php

namespace App\Modules\Receiving\Handlers;

use App\Field\Contracts\FieldCommandHandler;
use App\Models\User;
use App\Modules\Receiving\Contracts\GateLogServiceContract;

class GateLogArriveCommandHandler implements FieldCommandHandler
{
    public function __construct(
        private readonly GateLogServiceContract $gateLogs,
    ) {}

    public function handle(User $user, array $payload): array
    {
        $branchId = isset($payload['branch_id']) && is_numeric($payload['branch_id'])
            ? (int) $payload['branch_id']
            : (int) ($user->branches()->value('branches.id') ?? 0);

        /** @var array<string, bool> $docs */
        $docs = is_array($payload['documents_received'] ?? null) ? $payload['documents_received'] : [];

        $gateLog = $this->gateLogs->recordArrival([
            'branch_id' => $branchId,
            'truck_plate' => (string) ($payload['truck_plate'] ?? ''),
            'driver_name' => (string) ($payload['driver_name'] ?? ''),
            'driver_id_number' => (string) ($payload['driver_id_number'] ?? ''),
            'load_number' => isset($payload['load_number']) ? (string) $payload['load_number'] : null,
            'seal_number' => isset($payload['seal_number']) ? (string) $payload['seal_number'] : null,
            'po_id' => isset($payload['po_id']) && is_numeric($payload['po_id']) ? (int) $payload['po_id'] : null,
            'documents_received' => $docs,
            'client_uuid' => isset($payload['client_uuid']) ? (string) $payload['client_uuid'] : null,
            'notes' => isset($payload['notes']) ? (string) $payload['notes'] : null,
        ], $user);

        return [
            'gate_log_id' => $gateLog->id,
            'gate_log_no' => $gateLog->gate_log_no,
            'status' => $gateLog->status,
        ];
    }
}
