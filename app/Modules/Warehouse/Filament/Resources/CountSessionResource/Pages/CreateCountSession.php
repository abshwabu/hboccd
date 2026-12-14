<?php

namespace App\Modules\Warehouse\Filament\Resources\CountSessionResource\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Warehouse\Contracts\CountPlannerContract;
use App\Modules\Warehouse\Filament\Resources\CountSessionResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCountSession extends CreateRecord
{
    protected static string $resource = CountSessionResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();
        $branchId = app(BranchContextContract::class)->currentBranchId()
            ?? (int) ($user->branches()->value('branches.id') ?? 0);

        $witness = isset($data['witness_user_id']) && is_numeric($data['witness_user_id'])
            ? User::query()->find((int) $data['witness_user_id'])
            : null;

        return app(CountPlannerContract::class)->createManualCount(
            branchId: $branchId,
            type: (string) $data['type'],
            plannedDate: (string) $data['planned_date'],
            zoneId: isset($data['zone_id']) && is_numeric($data['zone_id']) ? (int) $data['zone_id'] : null,
            witness: $witness,
            productIds: [],
            creator: $user,
            notes: isset($data['notes']) ? (string) $data['notes'] : null,
        );
    }
}
