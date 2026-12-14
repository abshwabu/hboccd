<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Warehouse\Contracts\InvestigationServiceContract;
use App\Modules\Warehouse\Models\Investigation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class InvestigationService implements InvestigationServiceContract
{
    public function __construct(
        private readonly NotificationServiceContract $notifications,
    ) {}

    public function open(
        int $branchId,
        string $sourceType,
        int $sourceId,
        ?int $ownerId = null,
        string $ownerRole = 'Operations Manager',
        int $dueHours = 24,
        ?string $title = null,
        ?string $body = null,
    ): Investigation {
        $resolvedOwnerId = $ownerId ?? $this->resolveOwnerByRole($branchId, $ownerRole);
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        /** @var Investigation $investigation */
        $investigation = Investigation::withoutGlobalScopes()->create([
            'branch_id' => $branchId,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'due_at' => $now->addHours(max(1, $dueHours)),
            'owner_id' => $resolvedOwnerId,
            'status' => Investigation::STATUS_OPEN,
        ]);

        if ($resolvedOwnerId !== null) {
            $owner = User::query()->find($resolvedOwnerId);
            if ($owner !== null) {
                $this->notifications->notify(
                    recipients: $owner,
                    title: $title ?? 'Variance investigation opened',
                    body: $body ?? "An investigation (#{$investigation->id}) has been assigned to you and is due within {$dueHours} hours.",
                    meta: [
                        'type' => 'investigation_opened',
                        'branch_id' => $branchId,
                        'investigation_id' => $investigation->id,
                        'source_type' => $sourceType,
                        'source_id' => $sourceId,
                    ],
                );
            }
        }

        return $investigation;
    }

    private function resolveOwnerByRole(int $branchId, string $roleName): ?int
    {
        $roleIds = DB::table('roles')
            ->whereIn('name', [$roleName, 'Owner/General Manager'])
            ->orderByRaw('CASE WHEN name = ? THEN 0 ELSE 1 END', [$roleName])
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        foreach ($roleIds as $roleId) {
            $userId = DB::table('role_assignments')
                ->where('role_id', $roleId)
                ->where(static function ($q) use ($branchId): void {
                    $q->where('branch_id', $branchId)->orWhereNull('branch_id');
                })
                ->value('user_id');

            if ($userId !== null) {
                return (int) $userId;
            }
        }

        return null;
    }
}
