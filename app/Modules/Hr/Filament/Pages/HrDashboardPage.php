<?php

namespace App\Modules\Hr\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Hr\Contracts\OperatorLicenceCheck;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveRequest;
use App\Modules\Hr\Models\PayrollRun;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class HrDashboardPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'HR';

    protected static ?string $navigationLabel = 'HR Dashboard';

    protected static ?string $title = 'HR & Payroll Dashboard';

    protected static ?string $slug = 'hr-dashboard';

    protected static string $view = 'filament.pages.hr-dashboard';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'hr.employees.view', $branchId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getSummaryProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        $headcountByBranch = DB::table('employees')
            ->join('branches', 'branches.id', '=', 'employees.branch_id')
            ->whereIn('employees.status', [Employee::STATUS_ACTIVE, Employee::STATUS_ON_LEAVE])
            ->when($branchId !== null, static fn ($q) => $q->where('employees.branch_id', $branchId))
            ->groupBy('branches.id', 'branches.code', 'branches.name')
            ->selectRaw('branches.code, branches.name, COUNT(employees.id) as headcount')
            ->get()
            ->map(static fn (object $r): array => [
                'code' => (string) $r->code,
                'name' => (string) $r->name,
                'headcount' => (int) $r->headcount,
            ])->values()->all();

        $expiringLicences = $branchId !== null
            ? app(OperatorLicenceCheck::class)->expiringLicences($branchId, 30)
            : [];

        $pendingLeaveQuery = LeaveRequest::withoutGlobalScopes()
            ->where('status', LeaveRequest::STATUS_PENDING)
            ->orderBy('start_date');
        if ($branchId !== null) {
            $pendingLeaveQuery->where('branch_id', $branchId);
        }

        $runsQuery = PayrollRun::withoutGlobalScopes()->orderByDesc('period')->limit(6);
        if ($branchId !== null) {
            $runsQuery->where('branch_id', $branchId);
        }

        return [
            'headcount_by_branch' => $headcountByBranch,
            'expiring_licences' => $expiringLicences,
            'pending_leave_count' => $pendingLeaveQuery->count(),
            'recent_runs' => $runsQuery->get()->all(),
        ];
    }
}
