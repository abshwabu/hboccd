<?php

namespace App\Modules\Receiving\Contracts;

use App\Models\User;
use App\Modules\Receiving\Models\GateLog;
use Illuminate\Http\UploadedFile;

interface GateLogServiceContract
{
    /**
     * Record a truck arrival at the branch gate.
     *
     * @param  array{
     *     branch_id: int,
     *     truck_plate: string,
     *     driver_name: string,
     *     driver_id_number: string,
     *     arrived_at?: string|null,
     *     load_number?: string|null,
     *     seal_number?: string|null,
     *     documents_received?: array<string, bool>,
     *     po_id?: int|null,
     *     client_uuid?: string|null,
     *     notes?: string|null,
     * }  $data
     */
    public function recordArrival(array $data, User $securityOfficer): GateLog;

    /**
     * Admit an arrived truck after verifying required documents are flagged.
     *
     * @param  array<string, bool>|null  $documentsReceived
     */
    public function admit(GateLog $gateLog, ?array $documentsReceived, User $user): GateLog;

    /**
     * Move an admitted truck to offloading after Gate Pre-Offload Checklist is complete.
     */
    public function startOffloading(GateLog $gateLog, User $user): GateLog;

    /**
     * Release a truck from the compound.
     */
    public function release(GateLog $gateLog, User $user): GateLog;

    /**
     * Attach a document or seal photo to a gate log via Core AttachmentServiceContract.
     */
    public function attachPhoto(GateLog $gateLog, string $photoType, UploadedFile $file, User $user): int;
}
