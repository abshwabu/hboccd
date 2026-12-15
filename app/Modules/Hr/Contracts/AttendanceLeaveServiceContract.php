<?php

namespace App\Modules\Hr\Contracts;

use App\Models\User;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\LeaveRequest;
use App\Modules\Hr\Models\ShiftAssignment;

interface AttendanceLeaveServiceContract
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
    ): AttendanceRecord;

    /**
     * Import attendance records from CSV lines (employee_no,date,status,hours).
     */
    public function importAttendanceCsv(int $branchId, string $csvContent, User $actor): int;

    public function requestLeave(
        int $branchId,
        int $employeeId,
        int $leaveTypeId,
        string $startDate,
        string $endDate,
        string $days,
        User $requester,
        ?string $reason = null,
    ): LeaveRequest;

    public function approveLeave(LeaveRequest $request, User $manager): LeaveRequest;

    public function rejectLeave(LeaveRequest $request, User $manager, ?string $reason = null): LeaveRequest;

    public function assignShift(
        int $branchId,
        int $employeeId,
        int $shiftId,
        string $effectiveFrom,
        ?string $effectiveTo = null,
    ): ShiftAssignment;
}
