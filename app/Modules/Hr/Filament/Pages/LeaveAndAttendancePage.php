<?php

namespace App\Modules\Hr\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Hr\Contracts\AttendanceLeaveServiceContract;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveRequest;
use App\Modules\Hr\Models\LeaveType;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Throwable;

class LeaveAndAttendancePage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'HR';

    protected static ?string $navigationLabel = 'Leave & Attendance';

    protected static ?string $title = 'Leave Requests & Daily Attendance';

    protected static ?string $slug = 'leave-and-attendance';

    protected static ?int $navigationSort = 13;

    protected static string $view = 'filament.pages.hr-leave-attendance';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'hr.employees.view', $branchId);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recordAttendance')
                ->label('Record Attendance')
                ->icon('heroicon-o-clock')
                ->color('gray')
                ->form([
                    Select::make('employee_id')
                        ->label('Employee')
                        ->options(fn (): array => $this->branchEmployeeOptions())
                        ->searchable()
                        ->required(),
                    DatePicker::make('date')
                        ->label('Date')
                        ->default(now()->toDateString())
                        ->required(),
                    Select::make('status')
                        ->label('Attendance Status')
                        ->options([
                            'present' => 'Present',
                            'late' => 'Late',
                            'half_day' => 'Half Day',
                            'absent' => 'Absent',
                            'leave' => 'On Leave',
                        ])
                        ->default('present')
                        ->required(),
                    TextInput::make('hours')
                        ->label('Hours Worked')
                        ->numeric()
                        ->default('8.00')
                        ->required(),
                    TextInput::make('notes')
                        ->label('Notes')
                        ->maxLength(255),
                ])
                ->action(function (array $data): void {
                    $user = auth()->user();
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                    if (! $user instanceof User || $branchId <= 0) {
                        Notification::make()->title('Select a specific branch first')->danger()->send();

                        return;
                    }

                    try {
                        app(AttendanceLeaveServiceContract::class)->recordAttendance(
                            branchId: $branchId,
                            employeeId: (int) $data['employee_id'],
                            date: (string) $data['date'],
                            status: (string) $data['status'],
                            hours: (string) $data['hours'],
                            actor: $user,
                            notes: isset($data['notes']) ? (string) $data['notes'] : null,
                        );

                        Notification::make()->title('Attendance recorded')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Failed to record attendance')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('requestLeave')
                ->label('New Leave Request')
                ->icon('heroicon-o-plus')
                ->color('primary')
                ->form([
                    Select::make('employee_id')
                        ->label('Employee')
                        ->options(fn (): array => $this->branchEmployeeOptions())
                        ->searchable()
                        ->required(),
                    Select::make('leave_type_id')
                        ->label('Leave Type')
                        ->options(static fn (): array => LeaveType::query()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->map(static fn (mixed $v): string => (string) $v)
                            ->all())
                        ->required(),
                    DatePicker::make('start_date')
                        ->label('Start Date')
                        ->default(now()->toDateString())
                        ->required(),
                    DatePicker::make('end_date')
                        ->label('End Date')
                        ->default(now()->addDays(2)->toDateString())
                        ->required(),
                    TextInput::make('days')
                        ->label('Days Requested')
                        ->numeric()
                        ->default('1')
                        ->minValue(0.5)
                        ->required(),
                    Textarea::make('reason')
                        ->label('Reason')
                        ->rows(2)
                        ->maxLength(500),
                ])
                ->action(function (array $data): void {
                    $user = auth()->user();
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                    if (! $user instanceof User || $branchId <= 0) {
                        Notification::make()->title('Select a specific branch first')->danger()->send();

                        return;
                    }

                    try {
                        app(AttendanceLeaveServiceContract::class)->requestLeave(
                            branchId: $branchId,
                            employeeId: (int) $data['employee_id'],
                            leaveTypeId: (int) $data['leave_type_id'],
                            startDate: (string) $data['start_date'],
                            endDate: (string) $data['end_date'],
                            days: (string) $data['days'],
                            requester: $user,
                            reason: isset($data['reason']) ? (string) $data['reason'] : null,
                        );

                        Notification::make()->title('Leave request submitted')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Failed to submit leave request')->body($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }

    public function approveLeave(int $leaveRequestId): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return;
        }

        try {
            /** @var LeaveRequest $req */
            $req = LeaveRequest::withoutGlobalScopes()->findOrFail($leaveRequestId);
            app(AttendanceLeaveServiceContract::class)->approveLeave($req, $user);
            Notification::make()->title('Leave request approved')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Approval failed')->body($e->getMessage())->danger()->send();
        }
    }

    public function rejectLeave(int $leaveRequestId): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return;
        }

        try {
            /** @var LeaveRequest $req */
            $req = LeaveRequest::withoutGlobalScopes()->findOrFail($leaveRequestId);
            app(AttendanceLeaveServiceContract::class)->rejectLeave($req, $user, 'Rejected from HR Leave & Attendance page');
            Notification::make()->title('Leave request rejected')->warning()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Rejection failed')->body($e->getMessage())->danger()->send();
        }
    }

    /**
     * @return array<int, string>
     */
    private function branchEmployeeOptions(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        return Employee::withoutGlobalScopes()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereIn('status', [Employee::STATUS_ACTIVE, Employee::STATUS_ON_LEAVE])
            ->orderBy('full_name')
            ->get(['id', 'employee_no', 'full_name'])
            ->mapWithKeys(static fn (Employee $e): array => [$e->id => "{$e->full_name} ({$e->employee_no})"])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function getPageDataProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        $leaveRequests = LeaveRequest::withoutGlobalScopes()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('start_date')
            ->limit(40)
            ->get();

        $attendance = AttendanceRecord::withoutGlobalScopes()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(40)
            ->get();

        $empIds = array_values(array_unique(array_merge(
            $leaveRequests->pluck('employee_id')->all(),
            $attendance->pluck('employee_id')->all(),
        )));

        $empMap = Employee::withoutGlobalScopes()
            ->whereIn('id', $empIds !== [] ? $empIds : [0])
            ->get(['id', 'employee_no', 'full_name'])
            ->keyBy('id');

        $leaveTypes = LeaveType::query()->pluck('name', 'id')->all();

        $today = CarbonImmutable::now('Africa/Addis_Ababa')->toDateString();
        $presentToday = AttendanceRecord::withoutGlobalScopes()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereDate('date', $today)
            ->whereIn('status', ['present', 'late', 'half_day'])
            ->count();

        return [
            'leave_requests' => $leaveRequests,
            'attendance' => $attendance,
            'employees' => $empMap,
            'leave_types' => $leaveTypes,
            'pending_leave_count' => $leaveRequests->where('status', LeaveRequest::STATUS_PENDING)->count(),
            'present_today' => $presentToday,
        ];
    }
}
