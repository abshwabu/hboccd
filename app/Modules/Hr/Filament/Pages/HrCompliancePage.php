<?php

namespace App\Modules\Hr\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Hr\Contracts\OperatorLicenceCheck;
use App\Modules\Hr\Contracts\PayrollRunServiceContract;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrShortageRecovery;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Throwable;

class HrCompliancePage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'HR';

    protected static ?string $navigationLabel = 'Shortages & Licences';

    protected static ?string $title = 'Shortage Recoveries & Operator Licences';

    protected static ?string $slug = 'hr-compliance';

    protected static ?int $navigationSort = 14;

    protected static string $view = 'filament.pages.hr-compliance';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'hr.employees.view', $branchId);
    }

    public function approveShortage(int $recoveryId): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return;
        }

        try {
            /** @var HrShortageRecovery $recovery */
            $recovery = HrShortageRecovery::withoutGlobalScopes()->findOrFail($recoveryId);
            app(PayrollRunServiceContract::class)->approveShortageRecovery($recovery, $user);

            Notification::make()
                ->title('Shortage recovery approved for payroll deduction')
                ->body('This amount will be deducted automatically in the next monthly payroll run.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()->title('Approval failed')->body($e->getMessage())->danger()->send();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getComplianceDataProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        $shortages = HrShortageRecovery::withoutGlobalScopes()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $empMap = Employee::withoutGlobalScopes()
            ->whereIn('id', $shortages->pluck('employee_id')->unique()->all() ?: [0])
            ->get(['id', 'employee_no', 'full_name', 'position'])
            ->keyBy('id');

        $expiringLicences = $branchId !== null
            ? app(OperatorLicenceCheck::class)->expiringLicences($branchId, 60)
            : [];

        return [
            'shortages' => $shortages,
            'employees' => $empMap,
            'expiring_licences' => $expiringLicences,
            'pending_shortage_total' => (string) $shortages->where('status', HrShortageRecovery::STATUS_PENDING)->sum('amount'),
        ];
    }
}
