<?php

namespace App\Modules\Hr\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Services\WorkflowNotificationService;
use App\Modules\Hr\Contracts\PayrollRunServiceContract;
use App\Modules\Hr\Jobs\SendMonthlyPayrollRemindersJob;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\PayrollReminderSetting;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\Payslip;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PayrollPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'HR';

    protected static ?string $navigationLabel = 'Payroll & Reminders';

    protected static ?string $title = 'Payroll Management & Monthly Reminders';

    protected static ?string $slug = 'payroll';

    protected static ?int $navigationSort = 12;

    protected static string $view = 'filament.pages.payroll';

    public int $reminderDay = 25;

    public string $reminderTime = '09:00';

    public bool $reminderEnabled = true;

    public ?int $selectedRunId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();
        $access = app(AccessServiceContract::class);

        return $access->can($user, 'hr.payroll.view', $branchId)
            || $access->can($user, 'hr.employees.view', $branchId)
            || $access->can($user, 'finance.journals.view', $branchId);
    }

    public function mount(): void
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        if ($branchId !== null && $branchId > 0) {
            $setting = PayrollReminderSetting::forBranch($branchId);
            $this->reminderDay = $setting->day_of_month;
            $this->reminderTime = $setting->reminder_time;
            $this->reminderEnabled = $setting->is_enabled;
        }

        $latestRun = PayrollRun::withoutGlobalScopes()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->orderByDesc('period')
            ->orderByDesc('id')
            ->first(['id']);

        $this->selectedRunId = $latestRun !== null ? (int) $latestRun->id : null;
    }

    public function canConfigureReminder(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();
        $access = app(AccessServiceContract::class);

        return $access->hasRole($user, WorkflowNotificationService::FINANCE_AND_ADMIN_ROLES, $branchId)
            || $access->can($user, 'hr.payroll.approve', $branchId)
            || $access->can($user, 'finance.journals.post', $branchId);
    }

    public function saveReminderSchedule(): void
    {
        $user = auth()->user();
        if (! $user instanceof User || ! $this->canConfigureReminder()) {
            Notification::make()->title('Only Owner/Manager or Finance can update the payroll reminder schedule.')->danger()->send();

            return;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();
        if ($branchId === null || $branchId <= 0) {
            Notification::make()->title('Select a specific branch first to configure its payroll reminder.')->warning()->send();

            return;
        }

        $day = max(1, min(28, $this->reminderDay));
        $time = preg_match('/^\d{2}:\d{2}$/', $this->reminderTime) === 1 ? $this->reminderTime : '09:00';

        $setting = PayrollReminderSetting::forBranch($branchId);
        $setting->forceFill([
            'day_of_month' => $day,
            'reminder_time' => $time,
            'is_enabled' => $this->reminderEnabled,
            'updated_by' => $user->id,
        ])->save();

        $this->reminderDay = $day;
        $this->reminderTime = $time;

        Notification::make()
            ->title('Monthly payroll reminder saved')
            ->body($this->reminderEnabled
                ? "Finance & Owner will be reminded on day {$day} of every month at {$time} (EAT)."
                : 'Automatic monthly payroll reminders are paused for this branch.')
            ->success()
            ->send();
    }

    public function sendReminderNow(): void
    {
        if (! $this->canConfigureReminder()) {
            Notification::make()->title('Only Owner/Manager or Finance can trigger a payroll reminder.')->danger()->send();

            return;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();
        $count = (new SendMonthlyPayrollRemindersJob(
            forceSend: true,
            onlyBranchId: $branchId,
        ))->handle(app(WorkflowNotificationService::class));

        Notification::make()
            ->title("Payroll reminder sent to {$count} recipient(s)")
            ->body('Finance, Operations Manager, and Owner/General Manager have been notified in the top navbar.')
            ->success()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('calculatePayroll')
                ->label('Calculate Monthly Payroll')
                ->icon('heroicon-o-calculator')
                ->color('primary')
                ->modalHeading('Calculate Monthly Payroll Run')
                ->modalDescription('Computes gross salary, Ethiopian income tax, employee & employer pension, active loans, and approved shortage deductions for all active staff in this branch.')
                ->form([
                    TextInput::make('period')
                        ->label('Payroll Period (YYYY-MM)')
                        ->default(fn (): string => CarbonImmutable::now('Africa/Addis_Ababa')->format('Y-m'))
                        ->regex('/^\d{4}-\d{2}$/')
                        ->required(),
                    DatePicker::make('pay_date')
                        ->label('Pay Date')
                        ->default(fn (): string => CarbonImmutable::now('Africa/Addis_Ababa')->endOfMonth()->toDateString())
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $user = auth()->user();
                    if (! $user instanceof User) {
                        return;
                    }

                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                    if ($branchId <= 0) {
                        Notification::make()->title('Select a specific branch first')->danger()->send();

                        return;
                    }

                    try {
                        $run = app(PayrollRunServiceContract::class)->calculateRun(
                            branchId: $branchId,
                            period: (string) $data['period'],
                            payDate: (string) $data['pay_date'],
                            proposer: $user,
                        );

                        $this->selectedRunId = $run->id;

                        app(WorkflowNotificationService::class)->notifyRoles(
                            branchId: $branchId,
                            roleNames: WorkflowNotificationService::FINANCE_AND_ADMIN_ROLES,
                            title: "Payroll {$run->run_no} Calculated — Ready for Approval",
                            body: "Period {$run->period} payroll (Net ETB ".($run->totals['net'] ?? '0.00').') has been calculated and awaits approval.',
                            actionLabel: 'Review & Approve Payroll',
                            actionUrl: '/admin/payroll',
                            excludeUserId: $user->id,
                            color: 'info',
                        );

                        Notification::make()
                            ->title("Payroll {$run->run_no} calculated")
                            ->body('Payslips generated for '.$run->payslips->count().' employee(s). Finance & Owner notified.')
                            ->success()
                            ->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Payroll calculation failed')->body($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }

    public function selectRun(int $runId): void
    {
        $this->selectedRunId = $runId;
    }

    public function approveRun(int $runId): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return;
        }

        try {
            /** @var PayrollRun $run */
            $run = PayrollRun::withoutGlobalScopes()->findOrFail($runId);
            $approved = app(PayrollRunServiceContract::class)->approveRun($run, $user);

            app(WorkflowNotificationService::class)->notifyRoles(
                branchId: $approved->branch_id,
                roleNames: WorkflowNotificationService::FINANCE_AND_ADMIN_ROLES,
                title: "Payroll {$approved->run_no} Approved — Ready to Post to Finance",
                body: "Period {$approved->period} payroll has been approved. Finance can now post it to the General Ledger and disburse salaries.",
                actionLabel: 'Post Payroll to Finance',
                actionUrl: '/admin/payroll',
                excludeUserId: $user->id,
                color: 'success',
            );

            Notification::make()->title("Payroll {$approved->run_no} approved")->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Approval blocked')->body($e->getMessage())->danger()->send();
        }
    }

    public function postRun(int $runId): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return;
        }

        try {
            /** @var PayrollRun $run */
            $run = PayrollRun::withoutGlobalScopes()->findOrFail($runId);
            $posted = app(PayrollRunServiceContract::class)->postRun($run, $user);

            Notification::make()
                ->title("Payroll {$posted->run_no} posted to Finance")
                ->body('General Ledger journal (Account 6040 / 1021 / 2300) and Bank Statement disbursement recorded automatically.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()->title('Posting failed')->body($e->getMessage())->danger()->send();
        }
    }

    public function exportRunCsv(int $runId): StreamedResponse
    {
        /** @var PayrollRun $run */
        $run = PayrollRun::withoutGlobalScopes()->with('payslips')->findOrFail($runId);
        $empMap = Employee::withoutGlobalScopes()
            ->whereIn('id', $run->payslips->pluck('employee_id')->all())
            ->get(['id', 'employee_no', 'full_name', 'position', 'department', 'bank_account_ref'])
            ->keyBy('id');

        $filename = "payroll-{$run->run_no}.csv";

        return response()->streamDownload(static function () use ($run, $empMap): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Employee No',
                'Full Name',
                'Department',
                'Position',
                'Bank Account Ref',
                'Gross (ETB)',
                'Income Tax (ETB)',
                'Emp Pension (ETB)',
                'Employer Pension (ETB)',
                'Loans (ETB)',
                'Shortages (ETB)',
                'Net Pay (ETB)',
            ]);

            foreach ($run->payslips as $slip) {
                /** @var Payslip $slip */
                $emp = $empMap->get($slip->employee_id);
                fputcsv($handle, [
                    $emp?->employee_no ?? "#{$slip->employee_id}",
                    $emp?->full_name ?? "Employee #{$slip->employee_id}",
                    $emp?->department ?? '',
                    $emp?->position ?? '',
                    $emp?->bank_account_ref ?? '',
                    $slip->gross,
                    $slip->income_tax,
                    $slip->pension_employee,
                    $slip->pension_employer,
                    $slip->loans_deducted,
                    $slip->shortages_deducted,
                    $slip->net,
                ]);
            }

            $t = $run->totals ?? [];
            fputcsv($handle, [
                'TOTAL',
                '',
                '',
                '',
                '',
                $t['gross'] ?? '0.00',
                $t['income_tax'] ?? '0.00',
                $t['pension_employee'] ?? '0.00',
                $t['pension_employer'] ?? '0.00',
                $t['loans_deducted'] ?? '0.00',
                $t['shortages_deducted'] ?? '0.00',
                $t['net'] ?? '0.00',
            ]);

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayrollDataProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        $runs = PayrollRun::withoutGlobalScopes()
            ->withCount('payslips')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->orderByDesc('period')
            ->orderByDesc('id')
            ->limit(24)
            ->get();

        $selectedRun = $this->selectedRunId !== null
            ? $runs->firstWhere('id', $this->selectedRunId)
            : $runs->first();

        $payslips = [];
        if ($selectedRun instanceof PayrollRun) {
            $slips = Payslip::withoutGlobalScopes()
                ->where('payroll_run_id', $selectedRun->id)
                ->get();

            $empMap = Employee::withoutGlobalScopes()
                ->whereIn('id', $slips->pluck('employee_id')->all())
                ->get(['id', 'employee_no', 'full_name', 'department', 'position', 'bank_account_ref'])
                ->keyBy('id');

            foreach ($slips as $slip) {
                $emp = $empMap->get($slip->employee_id);
                $payslips[] = [
                    'employee_no' => $emp?->employee_no ?? "#{$slip->employee_id}",
                    'full_name' => $emp?->full_name ?? "Employee #{$slip->employee_id}",
                    'department' => $emp?->department ?? '—',
                    'bank_account_ref' => $emp?->bank_account_ref ?? '—',
                    'gross' => (string) $slip->gross,
                    'income_tax' => (string) $slip->income_tax,
                    'pension_employee' => (string) $slip->pension_employee,
                    'pension_employer' => (string) $slip->pension_employer,
                    'loans_deducted' => (string) $slip->loans_deducted,
                    'shortages_deducted' => (string) $slip->shortages_deducted,
                    'net' => (string) $slip->net,
                ];
            }
        }

        $activeStaffCount = Employee::withoutGlobalScopes()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereIn('status', [Employee::STATUS_ACTIVE, Employee::STATUS_ON_LEAVE])
            ->count();

        $monthlyBaseTotal = (string) Employee::withoutGlobalScopes()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereIn('status', [Employee::STATUS_ACTIVE, Employee::STATUS_ON_LEAVE])
            ->sum('base_salary');

        return [
            'runs' => $runs,
            'selected_run' => $selectedRun,
            'payslips' => $payslips,
            'active_staff_count' => $activeStaffCount,
            'monthly_base_total' => $monthlyBaseTotal,
            'can_configure_reminder' => $this->canConfigureReminder(),
        ];
    }
}
