<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Warehouse\Contracts\HousekeepingServiceContract;
use App\Modules\Warehouse\Models\HousekeepingLog;
use App\Modules\Warehouse\Notifications\WarehouseAlertNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class HousekeepingService implements HousekeepingServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly ChecklistServiceContract $checklists,
        private readonly NotificationServiceContract $notifications,
    ) {}

    public function completeAndSign(
        int $branchId,
        CarbonInterface|string $logDate,
        array $answers,
        User $supervisor,
        ?string $notes = null,
    ): HousekeepingLog {
        if (! $this->access->can($supervisor, 'warehouse.stock.approve', $branchId)) {
            throw new AuthorizationException('Only the Warehouse Supervisor (or higher) can sign off daily housekeeping.');
        }

        $date = $logDate instanceof CarbonInterface
            ? CarbonImmutable::instance($logDate)->setTimezone('Africa/Addis_Ababa')->toDateString()
            : CarbonImmutable::parse($logDate, 'Africa/Addis_Ababa')->toDateString();

        return DB::transaction(function () use ($branchId, $date, $answers, $supervisor, $notes): HousekeepingLog {
            /** @var HousekeepingLog $log */
            $log = HousekeepingLog::withoutGlobalScopes()->firstOrCreate(
                ['branch_id' => $branchId, 'log_date' => $date],
                ['notes' => $notes],
            );

            $this->checklists->recordRun(HousekeepingLog::TEMPLATE_CODE, $log, $branchId, $answers, $supervisor);
            $this->checklists->assertComplete(HousekeepingLog::TEMPLATE_CODE, $log);

            $log->forceFill([
                'supervisor_id' => $supervisor->id,
                'signed_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : $log->notes,
            ])->save();

            return $log->refresh();
        });
    }

    public function alertIfMissing(int $branchId, CarbonInterface|string|null $date = null): bool
    {
        $dateStr = $date instanceof CarbonInterface
            ? CarbonImmutable::instance($date)->setTimezone('Africa/Addis_Ababa')->toDateString()
            : ($date !== null ? CarbonImmutable::parse($date, 'Africa/Addis_Ababa')->toDateString() : CarbonImmutable::now('Africa/Addis_Ababa')->toDateString());

        $exists = HousekeepingLog::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->whereDate('log_date', $dateStr)
            ->whereNotNull('signed_at')
            ->exists();

        if ($exists) {
            return false;
        }

        $roleIds = DB::table('roles')
            ->whereIn('name', ['Warehouse Manager/Supervisor', 'Operations Manager', 'Quality and Safety Officer'])
            ->pluck('id')
            ->all();

        $userIds = DB::table('role_assignments')
            ->whereIn('role_id', $roleIds)
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->pluck('user_id')
            ->unique()
            ->all();

        $recipients = User::query()->whereIn('id', $userIds)->get();
        if ($recipients->isNotEmpty()) {
            $this->notifications->send(
                $recipients,
                new WarehouseAlertNotification(
                    title: "Missing Daily Housekeeping Checklist ({$dateStr})",
                    body: "The daily warehouse housekeeping checklist for {$dateStr} has not been completed and signed by the supervisor.",
                    alertType: 'missing_housekeeping',
                    data: ['branch_id' => $branchId, 'log_date' => $dateStr],
                ),
            );
        }

        return true;
    }
}
