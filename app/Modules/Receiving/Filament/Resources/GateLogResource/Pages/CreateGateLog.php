<?php

namespace App\Modules\Receiving\Filament\Resources\GateLogResource\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Receiving\Contracts\GateLogServiceContract;
use App\Modules\Receiving\Filament\Resources\GateLogResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateGateLog extends CreateRecord
{
    protected static string $resource = GateLogResource::class;

    public function mount(): void
    {
        parent::mount();

        $poId = request()->integer('po_id');
        if ($poId > 0) {
            $po = DB::table('purchase_orders')->where('id', $poId)->first(['id', 'load_number']);
            if ($po !== null) {
                $this->form->fill([
                    'po_id' => (int) $po->id,
                    'load_number' => is_string($po->load_number) ? $po->load_number : null,
                ]);
            }
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();
        $branchId = app(BranchContextContract::class)->currentBranchId()
            ?? (int) ($user->branches()->value('branches.id') ?? 0);

        /** @var array<string, bool> $docs */
        $docs = is_array($data['documents_received'] ?? null) ? $data['documents_received'] : [];

        return app(GateLogServiceContract::class)->recordArrival([
            'branch_id' => (int) $branchId,
            'truck_plate' => (string) $data['truck_plate'],
            'driver_name' => (string) $data['driver_name'],
            'driver_id_number' => (string) $data['driver_id_number'],
            'load_number' => isset($data['load_number']) ? (string) $data['load_number'] : null,
            'seal_number' => isset($data['seal_number']) ? (string) $data['seal_number'] : null,
            'po_id' => isset($data['po_id']) && $data['po_id'] !== '' ? (int) $data['po_id'] : null,
            'documents_received' => $docs,
            'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
        ], $user);
    }
}
