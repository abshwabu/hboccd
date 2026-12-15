<?php

namespace App\Modules\Hr\Services;

use App\Models\User;
use App\Modules\Hr\Contracts\AttendanceLeaveServiceContract;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveBalance;
use App\Modules\Hr\Models\LeaveRequest;
use App\Modules\Hr\Models\ShiftAssignment;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

class AttendanceLeaveService implements AttendanceLeaveServiceContract
{
    public function recordAttendance(
        int $branchId,
        int $employeeId,
        string $date,
        string $status,
        string $hours,
        User $actor,
        string $source = 'manual',
        ?string $notes = null,
    ): AttendanceRecord {
        if (! in_array($status, AttendanceRecord::STATUSES, true)) {
            throw new DomainException("Invalid attendance status [{$status}].");
        }

        /** @var AttendanceRecord $record */
        $record = AttendanceRecord::withoutGlobalScopes()->updateOrCreate(
            ['employee_id' => $employeeId, 'date' => $date],
            [
                'branch_id' => $branchId,
                'status' => $status,
                'hours' => (string) Rounding::money($hours),
                'source' => $source,
                'recorded_by' => $actor->id,
                'notes' => $notes,
            ],
        );

        return $record;
    }

    public function importAttendanceCsv(int $branchId, string $csvContent, User $actor): int
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($csvContent)) ?: [];
        $imported = 0;

        foreach ($lines as $idx => $raw) {
            $raw = trim($raw);
            if ($raw === '') {
                continue;
            }
            $cols = str_getcsv($raw);
            if ($idx === 0 && strtolower(trim((string) ($cols[0] ?? ''))) === 'employee_no') {
                continue;
            }

            $empNo = strtoupper(trim((string) ($cols[0] ?? '')));
            $date = trim((string) ($cols[1] ?? ''));
            $status = strtolower(trim((string) ($cols[2] ?? 'present')));
            $hours = trim((string) ($cols[3] ?? '8.00'));

            $empId = Employee::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->where('employee_no', $empNo)
                ->value('id');

            if ($empId === null || $date === '') {
                continue;
            }

            $this->recordAttendance($branchId, (int) $empId, $date, $status, $hours, $actor, 'import');
            $imported++;
        }

        return $imported;
    }

    public function requestLeave(
        int $branchId,
        int $employeeId,
        int $leaveTypeId,
        string $startDate,
        string $endDate,
        string $days,
        User $requester,
        ?string $reason = null,
    ): LeaveRequest {
        $daysDec = Rounding::money($days);
        if ($daysDec->compareTo(BigDecimal::zero()) <= 0) {
            throw new DomainException('Leave days must be positive.');
        }

        $year = CarbonImmutable::parse($startDate)->year;

        /** @var LeaveBalance|null $balance */
        $balance = LeaveBalance::withoutGlobalScopes()
            ->where('employee_id', $employeeId)
            ->where('leave_type_id', $leaveTypeId)
            ->where('year', $year)
            ->first();

        if ($balance !== null) {
            $available = BigDecimal::of($balance->entitled_days)
                ->plus($balance->carried_over_days)
                ->minus($balance->used_days);
            if ($daysDec->isGreaterThan($available)) {
                throw new DomainException("Insufficient leave balance: requested {$daysDec} days, available {$available} days.");
            }
        }

        /** @var LeaveRequest $req */
        $req = LeaveRequest::withoutGlobalScopes()->create([
            'branch_id' => $branchId,
            'employee_id' => $employeeId,
            'leave_type_id' => $leaveTypeId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'days' => (string) $daysDec,
            'reason' => $reason,
            'status' => LeaveRequest::STATUS_PENDING,
            'requested_by' => $requester->id,
        ]);

        return $req;
    }

    public function approveLeave(LeaveRequest $request, User $manager): LeaveRequest
    {
        if ($request->requested_by === $manager->id) {
            throw new DomainException('Separation of duties violation: requester cannot approve their own leave request.');
        }

        $empUserId = Employee::withoutGlobalScopes()->where('id', $request->employee_id)->value('user_id');
        if ($empUserId !== null && (int) $empUserId === $manager->id) {
            throw new DomainException('Separation of duties violation: an employee cannot approve their own leave.');
        }

        if ($request->status !== LeaveRequest::STATUS_PENDING) {
            throw new DomainException("Only pending leave requests can be approved (current status: {$request->status}).");
        }

        return DB::transaction(function () use ($request, $manager): LeaveRequest {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $year = $request->start_date->year;

            /** @var LeaveBalance|null $balance */
            $balance = LeaveBalance::withoutGlobalScopes()
                ->where('employee_id', $request->employee_id)
                ->where('leave_type_id', $request->leave_type_id)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if ($balance !== null) {
                $balance->forceFill([
                    'used_days' => (string) Rounding::money(BigDecimal::of($balance->used_days)->plus($request->days)),
                ])->save();
            }

            $request->forceFill([
                'status' => LeaveRequest::STATUS_APPROVED,
                'approved_by' => $manager->id,
                'approved_at' => $now,
            ])->save();

            // Mark leave dates in attendance_records
            $cursor = $request->start_date;
            while ($cursor->lessThanOrEqualTo($request->end_date)) {
                $this->recordAttendance(
                    $request->branch_id,
                    $request->employee_id,
                    $cursor->toDateString(),
                    AttendanceRecord::STATUS_LEAVE,
                    '8.00',
                    $manager,
                    'manual',
                    "Approved leave request #{$request->id}",
                );
                $cursor = $cursor->addDay();
            }

            return $request->refresh();
        });
    }

    public function rejectLeave(LeaveRequest $request, User $manager, ?string $reason = null): LeaveRequest
    {
        if ($request->requested_by === $manager->id) {
            throw new DomainException('Separation of duties violation: requester cannot reject their own leave request.');
        }

        $request->forceFill([
            'status' => LeaveRequest::STATUS_REJECTED,
            'approved_by' => $manager->id,
            'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            'reason' => $reason !== null ? trim(($request->reason ? $request->reason."\n" : '')."Rejected: {$reason}") : $request->reason,
        ])->save();

        return $request->refresh();
    }

    public function assignShift(
        int $branchId,
        int $employeeId,
        int $shiftId,
        string $effectiveFrom,
        ?string $effectiveTo = null,
    ): ShiftAssignment {
        /** @var ShiftAssignment $assignment */
        $assignment = ShiftAssignment::withoutGlobalScopes()->create([
            'branch_id' => $branchId,
            'employee_id' => $employeeId,
            'shift_id' => $shiftId,
            'effective_from' => $effectiveFrom,
            'effective_to' => $effectiveTo,
        ]);

        return $assignment;
    }
}
